<?php

namespace App\Services\Schedule;

use App\Models\Booking;
use App\Models\Calendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Слоты не хранятся, а вычисляются из недельного расписания: его правка сразу видна клиентам.
 */
final class Availability
{
    public const int SLOT_MINUTES = 60;

    /**
     * Дни, на которые открыта запись, со свободными местами.
     *
     * @return list<array{date: string, slots: list<array{starts_at: string, time: string, end_time: string, format: string, capacity: int, free: int}>}>
     */
    public function days(Calendar $calendar): array
    {
        $now = CarbonImmutable::now();
        $today = $calendar->today();
        $horizon = (int) config('booking.horizon_days');

        $bookings = $calendar->bookings()->active()
            ->overlapping($now, $today->addDays($horizon + 1)->utc())
            ->get(['starts_at', 'ends_at']);

        $days = [];

        for ($offset = 0; $offset < $horizon; $offset++) {
            $date = $today->addDays($offset);

            $slots = array_filter($this->slotsOn($calendar, $date), fn (Slot $slot) => $slot->startsAt > $now);

            $days[] = [
                'date' => $date->toDateString(),
                'slots' => array_values(array_map(fn (Slot $slot) => [
                    'starts_at' => $slot->startsAt->toIso8601ZuluString(),
                    'time' => $slot->startsAt->setTimezone($calendar->timezone)->format('H:i'),
                    'end_time' => $slot->endsAt->setTimezone($calendar->timezone)->format('H:i'),
                    'format' => $slot->format->value,
                    'capacity' => $slot->capacity,
                    'free' => max(0, $slot->capacity - $this->countOverlapping($bookings, $slot)),
                ], $slots)),
            ];
        }

        return $days;
    }

    /** Слот, на который сейчас можно записаться. Свободные места здесь не проверяются. */
    public function bookableSlot(Calendar $calendar, CarbonImmutable $startsAt): ?Slot
    {
        $lastDay = $calendar->today()->addDays((int) config('booking.horizon_days'));

        if ($startsAt <= CarbonImmutable::now() || $startsAt >= $lastDay) {
            return null;
        }

        return $this->slotAt($calendar, $startsAt);
    }

    /** Слот по точному времени начала или null, если такого времени нет в расписании. */
    public function slotAt(Calendar $calendar, CarbonImmutable $startsAt): ?Slot
    {
        $date = $startsAt->setTimezone($calendar->timezone)->startOfDay();

        foreach ($this->slotsOn($calendar, $date) as $slot) {
            if ($slot->startsAt->equalTo($startsAt)) {
                return $slot;
            }
        }

        return null;
    }

    /**
     * Предстоящие записи, для которых в текущем расписании больше нет времени.
     *
     * @return Collection<int, Booking>
     */
    public function outsideSchedule(Calendar $calendar): Collection
    {
        return $calendar->bookings()->active()->where('starts_at', '>', now())->orderBy('starts_at')->get()
            ->reject(fn (Booking $booking) => $this->slotAt($calendar, $booking->starts_at) !== null)
            ->values();
    }

    /** @return list<Slot> */
    private function slotsOn(Calendar $calendar, CarbonImmutable $date): array
    {
        if ($calendar->closedDates->contains('date', $date->toDateString())) {
            return [];
        }

        $slots = [];

        foreach ($calendar->intervals->where('weekday', $date->dayOfWeekIso) as $interval) {
            for ($minute = $interval->starts_at; $minute + self::SLOT_MINUTES <= $interval->ends_at; $minute += self::SLOT_MINUTES) {
                $local = $date->setTime(intdiv($minute, 60), $minute % 60);

                // При переводе часов такого времени может не быть: PHP молча сдвигает его, а мы пропускаем.
                if ($local->hour * 60 + $local->minute !== $minute) {
                    continue;
                }

                $slots[] = new Slot(
                    $local->utc(),
                    $local->utc()->addMinutes(self::SLOT_MINUTES),
                    $interval->format,
                    $interval->capacity,
                );
            }
        }

        return $slots;
    }

    /**
     * Считаем по пересечению, а не по равенству начала: после сдвига сетки старая запись 10:00–11:00
     * по-прежнему занимает время нового слота 10:30–11:30.
     *
     * @param  Collection<int, Booking>  $bookings
     */
    private function countOverlapping(Collection $bookings, Slot $slot): int
    {
        return $bookings
            ->filter(fn (Booking $booking) => $booking->starts_at < $slot->endsAt && $booking->ends_at > $slot->startsAt)
            ->count();
    }

    public function outsideNotice(Calendar $calendar): string
    {
        $count = $this->outsideSchedule($calendar)->count();

        return $count > 0 ? " Записей вне расписания: {$count}. Они не отменены, проверьте их." : '';
    }
}
