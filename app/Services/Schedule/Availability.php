<?php

namespace App\Services\Schedule;

use App\Models\Calendar;
use Carbon\CarbonImmutable;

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

        $busy = $this->busyTimes($calendar, $now, $today->addDays($horizon + 1)->utc());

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
                    'free' => max(0, $slot->capacity - $this->countOverlapping($busy, $slot)),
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
     * Чего не хватает предстоящим записям в текущем расписании.
     *
     * @return array{outside: int, crowded: int} записей без времени и времён, где записано больше, чем мест
     */
    public function conflicts(Calendar $calendar): array
    {
        $result = ['outside' => 0, 'crowded' => 0];

        // Расписание проверяем один раз на каждое время, а не на каждую запись.
        $times = $calendar->bookings()->active()->where('starts_at', '>', now())
            ->selectRaw('starts_at, count(*) as total')
            ->groupBy('starts_at')
            ->get();

        foreach ($times as $row) {
            $slot = $this->slotAt($calendar, $row->starts_at);
            $total = (int) $row->getAttribute('total');

            if ($slot === null) {
                $result['outside'] += $total;
            } elseif ($total > $slot->capacity) {
                $result['crowded']++;
            }
        }

        return $result;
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
     * Сколько человек занимает каждый отрезок времени. Считает база: перебирать модели записей
     * для каждого слота у популярного администратора пришлось бы секундами.
     *
     * @return list<array{int, int, int}> начало, конец, число записей
     */
    private function busyTimes(Calendar $calendar, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values($calendar->bookings()->active()->overlapping($from, $to)->toBase()
            ->selectRaw('extract(epoch from starts_at)::bigint as starts, extract(epoch from ends_at)::bigint as ends, count(*) as total')
            ->groupBy('starts_at', 'ends_at')
            ->get()
            ->map(fn (object $row) => [(int) $row->starts, (int) $row->ends, (int) $row->total])
            ->all());
    }

    /**
     * Считаем по пересечению, а не по равенству начала: после сдвига сетки старая запись 10:00–11:00
     * по-прежнему занимает время нового слота 10:30–11:30.
     *
     * @param  list<array{int, int, int}>  $busy
     */
    private function countOverlapping(array $busy, Slot $slot): int
    {
        [$start, $end] = [$slot->startsAt->getTimestamp(), $slot->endsAt->getTimestamp()];
        $count = 0;

        foreach ($busy as [$starts, $ends, $total]) {
            $count += $starts < $end && $ends > $start ? $total : 0;
        }

        return $count;
    }

    public function conflictsNotice(Calendar $calendar): string
    {
        ['outside' => $outside, 'crowded' => $crowded] = $this->conflicts($calendar);

        return ($outside > 0 ? " Записей вне расписания: {$outside}. Они не отменены, проверьте их." : '')
            .($crowded > 0 ? " Записано больше людей, чем мест: {$crowded}. Проверьте список записей." : '');
    }
}
