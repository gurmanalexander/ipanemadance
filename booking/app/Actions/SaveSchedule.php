<?php

namespace App\Actions;

use App\Models\Calendar;
use App\Support\Minutes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SaveSchedule
{
    /**
     * @param  list<array{weekday: int, starts_at: string, ends_at: string, format: string, capacity: int}>  $intervals
     * @param  list<string>  $closedDates
     */
    public function handle(Calendar $calendar, array $intervals, array $closedDates): void
    {
        DB::transaction(function () use ($calendar, $intervals, $closedDates) {
            $calendar = Calendar::query()->lockForUpdate()->findOrFail($calendar->id);

            $calendar->intervals()->delete();
            $calendar->intervals()->createMany(array_map(fn (array $interval) => [
                ...$interval,
                'starts_at' => Minutes::fromTime($interval['starts_at']),
                'ends_at' => Minutes::fromTime($interval['ends_at']),
            ], $intervals));

            $calendar->closedDates()->delete();
            $calendar->closedDates()->createMany(array_map(fn (string $date) => ['date' => $date], array_unique($closedDates)));

            // Ссылка появляется один раз и не меняется: клиенты уже могли её сохранить.
            if ($calendar->slug === null && $intervals !== []) {
                $calendar->update(['slug' => $this->makeSlug($calendar)]);
            }
        });
    }

    private function makeSlug(Calendar $calendar): string
    {
        $name = Str::limit(Str::slug((string) $calendar->business_name, language: 'ru'), 40, '');

        // 8 случайных символов: ссылку нельзя угадать по названию бизнеса, а совпадения практически исключены.
        return ltrim($name.'-'.Str::lower(Str::random(8)), '-');
    }
}
