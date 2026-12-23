<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Models\Booking;
use App\Models\Calendar;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Services\Health;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** То, без чего нельзя пускать настоящих клиентов: удаление данных, мониторинг, проверка настроек. */
final class OperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_deletes_the_account_and_external_systems_learn_about_it(): void
    {
        Http::fake();
        $calendar = Calendar::factory()->create(['webhook_mode' => 'custom', 'webhook_url' => 'https://93.184.216.34/hook']);
        $client = User::factory()->create();
        Booking::factory()->for($calendar)->for($client, 'client')->create(['starts_at' => now()->addDay()->startOfHour()]);
        Booking::factory()->for($calendar)->for($client, 'client')->create(['starts_at' => now()->subDay()->startOfHour()]);
        $stranger = Booking::factory()->for($calendar)->create(['starts_at' => now()->addDays(2)->startOfHour()]);

        $this->actingAs($client)->delete('/account')->assertRedirect('/');

        $this->assertGuest();
        $this->assertModelMissing($client);
        $this->assertSame([$stranger->id], Booking::query()->pluck('id')->all());

        // Событие об отмене пережило удаление записи и доставлено.
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['event'] === 'booking.cancelled');
        $this->assertSame(DeliveryStatus::Delivered, WebhookDelivery::query()->sole()->status);
        $this->get('/my')->assertRedirect('/login');
    }

    public function test_administrator_cannot_leave_clients_with_a_booking_to_nobody(): void
    {
        $calendar = Calendar::factory()->create(['slug' => 'ritm']);
        $booking = Booking::factory()->for($calendar)->create(['starts_at' => now()->addDay()->startOfHour()]);

        $this->actingAs($calendar->user)->delete('/account')->assertSessionHas('error');
        $this->assertModelExists($calendar);

        $this->delete("/admin/bookings/{$booking->id}");
        $this->delete('/account')->assertRedirect('/');
        $this->assertModelMissing($calendar);
        $this->get('/c/ritm')->assertNotFound();
        $this->assertModelExists($booking->client);
    }

    public function test_help_opens_for_the_right_audience(): void
    {
        $audience = fn (string $url) => $this->get($url)->assertOk()->viewData('page')['props']['audience'];

        $this->assertSame('client', $audience('/help'));
        $this->assertSame('admin', $audience('/help/admin'));
        $this->get('/help/other')->assertNotFound();
        $this->actingAs(Calendar::factory()->create()->user);
        $this->assertSame('admin', $audience('/help'));
    }

    public function test_health_notices_stopped_processes(): void
    {
        $this->getJson('/health')->assertStatus(503)->assertJson(['database' => 'ok', 'scheduler' => 'fail', 'queue' => 'fail']);

        $this->artisan('schedule:run');
        $this->getJson('/health')->assertOk();

        $this->travel(10)->minutes();
        $this->getJson('/health')->assertStatus(503);

        app(Health::class)->beat('scheduler');
        app(Health::class)->beat('queue');
        $this->getJson('/health')->assertOk();
    }

    public function test_old_journal_is_removed_but_undelivered_events_stay(): void
    {
        Http::fake();
        $calendar = Calendar::factory()->create(['webhook_mode' => 'custom', 'webhook_url' => 'https://93.184.216.34/hook']);
        foreach ([1, 2] as $day) {
            $booking = Booking::factory()->for($calendar)->create(['starts_at' => now()->addDays($day)->startOfHour()]);
            $this->actingAs($calendar->user)->delete("/admin/bookings/{$booking->id}");
        }
        $waiting = WebhookDelivery::query()->firstOrFail();
        $waiting->update(['status' => DeliveryStatus::Pending]);

        $this->travel(91)->days();
        $this->artisan('model:prune', ['--model' => [WebhookDelivery::class]]);

        $this->assertSame([$waiting->id], WebhookDelivery::query()->pluck('id')->all());
    }

    public function test_preflight_stops_a_release_with_demo_settings(): void
    {
        $this->artisan('app:preflight')->assertFailed();

        $this->app['env'] = 'production';
        config([
            'app.debug' => false,
            'app.url' => 'https://okoshko.example',
            'session.secure' => true,
            'booking.otp.driver' => 'smsru',
            'booking.otp.smsru.api_id' => 'key',
            'booking.webhooks.sink_enabled' => false,
            'booking.webhooks.allow_insecure_targets' => false,
            'booking.operator' => ['name' => 'ООО «Пример»', 'contact' => 'privacy@okoshko.example'],
        ]);
        $this->artisan('app:preflight')->assertSuccessful();

        config(['booking.otp.driver' => 'log']);
        $this->artisan('app:preflight')->expectsOutputToContain('OTP_DRIVER')->assertFailed();
    }
}
