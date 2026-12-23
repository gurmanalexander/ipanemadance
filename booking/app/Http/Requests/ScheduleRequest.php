<?php

namespace App\Http\Requests;

use App\Enums\BookingFormat;
use App\Models\User;
use App\Services\Schedule\Availability;
use App\Support\Minutes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ScheduleRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'intervals' => ['present', 'list', 'max:84'],
            'intervals.*.weekday' => ['required', 'integer', 'between:1,7'],
            'intervals.*.starts_at' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'intervals.*.ends_at' => ['required', 'string', 'regex:/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/'],
            'intervals.*.format' => ['required', Rule::enum(BookingFormat::class)],
            'intervals.*.capacity' => ['required', 'integer', 'between:1,100'],
            'closed_dates' => ['present', 'list', 'max:366'],
            'closed_dates.*' => ['required', 'string', 'date_format:Y-m-d'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['intervals.*.capacity.*' => 'В группе должно быть от 2 до 100 мест.'];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var User $user */
            $user = $this->user();
            $intervals = $this->array('intervals');

            if ($intervals === [] && $user->calendar?->slug === null) {
                $validator->errors()->add('intervals', 'Включите хотя бы один рабочий день.');
            }

            foreach ($intervals as $index => $interval) {
                $start = Minutes::fromTime($interval['starts_at']);
                $end = Minutes::fromTime($interval['ends_at']);

                if ($end - $start < Availability::SLOT_MINUTES) {
                    $validator->errors()->add("intervals.{$index}.ends_at", 'Нужен хотя бы один час: запись длится 60 минут.');

                    continue;
                }

                if ($interval['format'] === BookingFormat::Group->value && $interval['capacity'] < 2) {
                    $validator->errors()->add("intervals.{$index}.capacity", 'В группе должно быть от 2 до 100 мест.');
                }

                foreach (array_slice($intervals, 0, $index) as $other) {
                    $overlaps = (int) $other['weekday'] === (int) $interval['weekday']
                        && Minutes::fromTime($other['starts_at']) < $end
                        && Minutes::fromTime($other['ends_at']) > $start;

                    if ($overlaps) {
                        $validator->errors()->add("intervals.{$index}.starts_at", "Пересекается с {$other['starts_at']}–{$other['ends_at']}.");

                        break;
                    }
                }
            }
        }];
    }

    /** @return list<array{weekday: int, starts_at: string, ends_at: string, format: string, capacity: int}> */
    public function intervals(): array
    {
        return array_values(array_map(fn (array $interval) => [
            'weekday' => (int) $interval['weekday'],
            'starts_at' => $interval['starts_at'],
            'ends_at' => $interval['ends_at'],
            'format' => $interval['format'],
            'capacity' => $interval['format'] === BookingFormat::Individual->value ? 1 : (int) $interval['capacity'],
        ], $this->validated('intervals')));
    }

    /** @return list<string> */
    public function closedDates(): array
    {
        /** @var User $user */
        $user = $this->user();
        $today = $user->calendar?->today()->toDateString() ?? now()->toDateString();

        return array_values(array_filter($this->validated('closed_dates'), fn (string $date) => $date >= $today));
    }
}
