<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Calendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_has_security_headers(): void
    {
        foreach (['/' => 200, '/unknown' => 404, '/c/unknown' => 404] as $path => $status) {
            $response = $this->get($path)->assertStatus($status);
            $this->assertStringContainsString("default-src 'self'", (string) $response->headers->get('Content-Security-Policy'));
            $response->assertHeader('X-Frame-Options', 'DENY');
        }
    }

    public function test_https_behind_a_trusted_proxy(): void
    {
        $headers = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.77'];

        $this->get('/', $headers)->assertHeaderMissing('Strict-Transport-Security');

        config(['trustedproxy.proxies' => '*']);
        $this->get('/', $headers)->assertHeader('Strict-Transport-Security');
        $this->assertSame('203.0.113.77', request()->ip());
    }

    public function test_broken_encoding_is_a_client_error(): void
    {
        $this->post('/register/code', ['first_name' => "\xFF1", 'last_name' => 'Имя', 'phone' => '+79000000001'])->assertStatus(400);
    }

    public function test_schedule_accepts_only_lists(): void
    {
        $interval = ['weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '12:00', 'format' => 'individual', 'capacity' => 1];

        $this->actingAs($this->administrator())
            ->put('/admin/schedule', ['intervals' => ['-5' => $interval, '0' => $interval], 'closed_dates' => []])
            ->assertSessionHasErrors('intervals');
    }

    public function test_limit_is_reported_as_an_error(): void
    {
        for ($i = 0; $i < 61; $i++) {
            $response = $this->post('/login/code', ['phone' => '1']);
        }

        // Сообщение видно человеку, а интерфейс остаётся на том же шаге.
        $response->assertRedirect()->assertSessionHas('error')->assertSessionHasErrors('request');
    }

    public function test_changing_the_timezone_warns_about_bookings_outside_the_schedule(): void
    {
        $calendar = Calendar::factory()->create();
        $calendar->intervals()->create(['weekday' => 2, 'starts_at' => 600, 'ends_at' => 660, 'format' => 'individual', 'capacity' => 1]);
        Booking::factory()->for($calendar)->create(['starts_at' => '2027-02-02T07:00:00Z']);

        $data = ['first_name' => 'Анна', 'last_name' => 'Смирнова', 'business_name' => '', 'timezone' => 'Europe/Moscow'];
        $this->actingAs($calendar->user)->put('/admin/settings', $data)->assertSessionHas('success', 'Настройки сохранены.');
        $this->put('/admin/settings', [...$data, 'timezone' => 'Asia/Vladivostok'])
            ->assertSessionHas('success', 'Настройки сохранены. Записей вне расписания: 1. Они не отменены, проверьте их.');
    }
}
