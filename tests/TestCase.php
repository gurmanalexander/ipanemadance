<?php

namespace Tests;

use App\Models\Calendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    /** Понедельник, 10:00 в Москве. */
    protected const string NOW = '2027-02-01 07:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
    }

    /** @param array<string, mixed> $overrides */
    protected function bookAsGuest(Calendar $calendar, string $startsAt, string $phone = '+79000000001', array $overrides = []): TestResponse
    {
        $data = ['starts_at' => $startsAt, 'first_name' => 'Мария', 'last_name' => 'Кузнецова', 'phone' => $phone, ...$overrides];

        auth()->logout();
        $this->post(route('booking.code', $calendar->slug), $data)->assertSessionHasNoErrors();

        return $this->post(route('booking.store', $calendar->slug), ['code' => '0000', ...$data]);
    }

    protected function administrator(?Calendar $calendar = null): User
    {
        return ($calendar ?? Calendar::factory()->create())->user;
    }
}
