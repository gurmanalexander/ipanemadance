<?php

namespace Database\Factories;

use App\Enums\BookingFormat;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Calendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'calendar_id' => Calendar::factory(),
            'client_id' => User::factory(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone' => fn (array $attributes) => User::query()->whereKey($attributes['client_id'])->value('phone'),
            'format' => BookingFormat::Individual,
            'starts_at' => now()->addDay()->startOfHour(),
            'ends_at' => fn (array $attributes) => CarbonImmutable::parse($attributes['starts_at'])->addHour(),
            'status' => BookingStatus::Active,
        ];
    }
}
