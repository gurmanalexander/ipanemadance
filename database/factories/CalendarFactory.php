<?php

namespace Database\Factories;

use App\Enums\WebhookMode;
use App\Models\Calendar;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Calendar> */
class CalendarFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'business_name' => 'Студия',
            'slug' => 'studio-'.Str::lower(Str::random(8)),
            'timezone' => 'Europe/Moscow',
            'webhook_mode' => WebhookMode::Off,
            'webhook_secret' => 'secret',
        ];
    }

    /** Каждый день с 10:00 до 18:00. */
    public function openDaily(int $capacity = 1, int $from = 600, int $to = 1080): static
    {
        return $this->afterCreating(fn (Calendar $calendar) => $calendar->intervals()->createMany(
            array_map(fn (int $weekday) => [
                'weekday' => $weekday,
                'starts_at' => $from,
                'ends_at' => $to,
                'format' => $capacity === 1 ? 'individual' : 'group',
                'capacity' => $capacity,
            ], range(1, 7)),
        ));
    }
}
