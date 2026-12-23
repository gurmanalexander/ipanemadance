<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookMode;
use App\Jobs\DeliverWebhook;
use App\Models\Booking;
use App\Models\Calendar;
use App\Models\WebhookDelivery;
use App\Services\Webhooks\UnsafeUrl;
use App\Services\Webhooks\UrlGuard;
use App\Services\Webhooks\WebhookSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private const string SLOT = '2027-02-02T07:00:00Z';

    private function calendar(WebhookMode $mode = WebhookMode::Custom): Calendar
    {
        // IP вместо имени: тест не зависит от DNS.
        return Calendar::factory()->openDaily()->create(['webhook_mode' => $mode, 'webhook_url' => 'https://93.184.216.34/hook']);
    }

    public function test_booking_and_cancellation_are_sent_with_signature(): void
    {
        Http::fake(['*' => Http::response(status: 204)]);
        $calendar = $this->calendar();

        $this->bookAsGuest($calendar, self::SLOT);
        $this->delete('/my/bookings/'.Booking::query()->sole()->id);

        Http::assertSentCount(2);
        [$created, $cancelled] = Http::recorded()->map(fn (array $pair) => $pair[0])->all();

        $this->assertSame('https://93.184.216.34/hook', $created->url());
        $this->assertSame('booking.created', $created['event']);
        $this->assertSame('+79000000001', $created['data']['client']['phone']);
        $this->assertSame('2027-02-02T10:00:00+03:00', $created['data']['booking']['starts_at']);
        $this->assertSame('booking.cancelled', $cancelled['event']);
        $this->assertNull($created['data']['booking']['cancelled_at']);
        $this->assertSame('client', $cancelled['data']['booking']['cancelled_by']);
        $this->assertSame('2027-02-01T07:00:00Z', $cancelled['data']['booking']['cancelled_at']);
        $this->assertNotSame($created['id'], $cancelled['id']);

        /** @var Request $created */
        $this->assertSame($created->header('X-Webhook-Signature')[0], WebhookSignature::make(
            $created->body(), (int) $created->header('X-Webhook-Timestamp')[0], 'secret',
        ));
        $this->assertSame(2, WebhookDelivery::query()->where('status', DeliveryStatus::Delivered)->count());
    }

    public function test_cancellation_by_the_administrator_is_sent_too(): void
    {
        Http::fake();
        $calendar = $this->calendar();
        $booking = Booking::factory()->for($calendar)->create(['starts_at' => self::SLOT, 'last_name' => null]);

        $this->actingAs($calendar->user)->delete("/admin/bookings/{$booking->id}");

        Http::assertSent(fn (Request $request) => $request['event'] === 'booking.cancelled'
            && $request['data']['booking']['cancelled_by'] === 'admin'
            && $request['data']['client']['last_name'] === null);
        Http::assertSentCount(1);
    }

    public function test_client_gets_an_sms_when_the_administrator_cancels(): void
    {
        config(['booking.otp.driver' => 'http', 'booking.otp.http.url' => 'https://sms.example/send', 'booking.otp.http.token' => 'token']);
        Http::fake();
        $calendar = $this->calendar();
        $byAdmin = Booking::factory()->for($calendar)->create(['starts_at' => self::SLOT]);
        $byClient = Booking::factory()->for($calendar)->create(['starts_at' => self::SLOT]);

        $this->actingAs($calendar->user)->delete("/admin/bookings/{$byAdmin->id}")->assertSessionHas('success', 'Запись отменена. Клиенту отправляем SMS.');
        $this->actingAs($byClient->client)->delete("/my/bookings/{$byClient->id}");

        $sms = Http::recorded(fn (Request $request) => $request->url() === 'https://sms.example/send');
        $this->assertCount(1, $sms);
        $this->assertSame($byAdmin->phone, $sms->first()[0]['phone']);
        $this->assertStringContainsString($calendar->publicUrl(), $sms->first()[0]['text']);
    }

    public function test_repeated_cancellation_sends_one_event(): void
    {
        Http::fake();
        $calendar = $this->calendar();
        $booking = Booking::factory()->for($calendar)->create(['starts_at' => self::SLOT]);

        $this->actingAs($booking->client)->delete("/my/bookings/{$booking->id}");
        $this->delete("/my/bookings/{$booking->id}");

        Http::assertSentCount(1);
    }

    public function test_nothing_is_recorded_when_webhook_is_off(): void
    {
        $this->bookAsGuest($this->calendar(WebhookMode::Off), self::SLOT);

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseEmpty('webhook_deliveries');
    }

    public function test_broken_receiver_does_not_break_booking_and_is_retried(): void
    {
        Http::fake(['*' => Http::sequence()->push(status: 500)->pushFailedConnection()->push(status: 200)]);

        $this->bookAsGuest($this->calendar(), self::SLOT)->assertSessionHasNoErrors();
        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame([DeliveryStatus::Pending, 1, 500], [$delivery->status, $delivery->attempts, $delivery->response_status]);

        // Раньше времени повтора ничего не отправляется.
        $this->artisan('webhooks:retry');
        Http::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->artisan('webhooks:retry');
        $this->assertSame(2, $delivery->refresh()->attempts);

        $this->travel(5 * 60 + 1)->seconds();
        $this->artisan('webhooks:retry');
        $this->assertSame(DeliveryStatus::Delivered, $delivery->refresh()->status);
        $this->assertNull($delivery->error);

        $ids = Http::recorded()->map(fn (array $pair) => $pair[0]->header('X-Webhook-Id')[0])->unique();
        $this->assertCount(1, $ids, 'При повторах идентификатор события один и тот же');
    }

    public function test_delivery_fails_after_the_last_attempt_and_can_be_retried_manually(): void
    {
        Http::fake(['*' => Http::response(status: 503)]);
        $calendar = $this->calendar();
        $this->bookAsGuest($calendar, self::SLOT);

        foreach (config('booking.webhooks.backoff_minutes') as $minutes) {
            $this->travel($minutes * 60 + 1)->seconds();
            $this->artisan('webhooks:retry');
        }

        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame([DeliveryStatus::Failed, 6], [$delivery->status, $delivery->attempts]);

        $this->travel(1)->day();
        $this->artisan('webhooks:retry');
        Http::assertSentCount(6);

        $this->actingAs($this->administrator())->post("/admin/webhook/deliveries/{$delivery->id}/retry")->assertNotFound();

        Http::swap(new Factory);
        Http::fake(['*' => Http::response()]);
        $this->actingAs($calendar->user)->post("/admin/webhook/deliveries/{$delivery->id}/retry");
        $this->assertSame(DeliveryStatus::Delivered, $delivery->refresh()->status);
    }

    public function test_retried_creation_is_followed_by_the_cancellation(): void
    {
        Http::fake();
        $calendar = $this->calendar();
        $this->bookAsGuest($calendar, self::SLOT);
        $this->delete('/my/bookings/'.Booking::query()->sole()->id);

        // Создание так и не дошло, а отмену внешняя система уже получила.
        $created = WebhookDelivery::query()->where('event', 'booking.created')->sole();
        $created->update(['status' => DeliveryStatus::Failed]);

        Http::swap(new Factory);
        Http::fake();
        $this->actingAs($calendar->user)->post("/admin/webhook/deliveries/{$created->id}/retry");

        $this->assertSame(['booking.created', 'booking.cancelled'], Http::recorded()->map(fn (array $pair) => $pair[0]['event'])->all());
    }

    public function test_cancellation_is_not_lost_while_the_webhook_is_off(): void
    {
        Http::fake(['*' => Http::response(status: 503)]);
        $calendar = $this->calendar();
        $this->bookAsGuest($calendar, self::SLOT);
        $calendar->update(['webhook_mode' => WebhookMode::Off]);
        $this->delete('/my/bookings/'.Booking::query()->sole()->id);
        $this->travel(2)->minutes();
        $this->artisan('webhooks:retry');

        Http::swap(new Factory);
        Http::fake();
        $calendar->update(['webhook_mode' => WebhookMode::Custom]);
        $created = WebhookDelivery::query()->where('event', 'booking.created')->sole();
        $this->actingAs($calendar->user)->post("/admin/webhook/deliveries/{$created->id}/retry");

        $this->assertSame(['booking.created', 'booking.cancelled'], Http::recorded()->map(fn (array $pair) => $pair[0]['event'])->all());
    }

    public function test_journal_explains_why_a_cancellation_waits(): void
    {
        Http::fake(['*' => Http::response(status: 503)]);
        $calendar = $this->calendar();
        $this->bookAsGuest($calendar, self::SLOT);
        $this->delete('/my/bookings/'.Booking::query()->sole()->id);

        $this->actingAs($calendar->user)->get('/admin/webhook')->assertInertia(fn ($page) => $page
            ->where('deliveries.data.0.event', 'booking.cancelled')->where('deliveries.data.0.waits_for_previous', true)
            ->where('deliveries.data.1.waits_for_previous', false));
    }

    public function test_one_event_is_never_sent_by_two_workers(): void
    {
        Queue::fake();
        $this->bookAsGuest($this->calendar(), self::SLOT);
        $id = WebhookDelivery::query()->sole()->id;

        // Второй обработчик берёт то же событие, пока первый ждёт ответа.
        $requests = 0;
        Http::fake(function () use ($id, &$requests) {
            if (++$requests === 1) {
                app()->call([new DeliverWebhook($id), 'handle']);
            }

            return Http::response();
        });
        app()->call([new DeliverWebhook($id), 'handle']);

        $this->assertSame(1, $requests);
    }

    public function test_events_of_one_booking_arrive_in_order(): void
    {
        Http::fake(['*' => Http::sequence()->push(status: 500)->push(status: 200)->push(status: 200)]);

        $this->bookAsGuest($this->calendar(), self::SLOT);
        $this->delete('/my/bookings/'.Booking::query()->sole()->id);
        Http::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->artisan('webhooks:retry');

        $this->assertSame(['booking.created', 'booking.created', 'booking.cancelled'], Http::recorded()->map(fn (array $pair) => $pair[0]['event'])->all());
        $this->assertSame(2, WebhookDelivery::query()->where('status', DeliveryStatus::Delivered)->count());
    }

    public function test_unexpected_failure_is_visible_and_not_endless(): void
    {
        Http::fake(fn () => throw new \RuntimeException('Сбой'));
        $this->bookAsGuest($this->calendar(), self::SLOT)->assertSessionHasNoErrors();

        for ($i = 0; $i < 10; $i++) {
            $this->travel(1)->day();
            $this->artisan('webhooks:retry');
        }

        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame([DeliveryStatus::Failed, 6, 'Не удалось отправить событие'], [$delivery->status, $delivery->attempts, $delivery->error]);
    }

    public function test_event_left_by_a_crashed_worker_stops_after_the_last_attempt(): void
    {
        Http::fake();
        Queue::fake();
        $this->bookAsGuest($this->calendar(), self::SLOT);
        $delivery = WebhookDelivery::query()->sole();

        // Процесс упал на второй попытке: после двух минут событие берёт другой.
        $delivery->update(['attempts' => 2, 'next_attempt_at' => now()->addMinutes(2)]);
        app()->call([new DeliverWebhook($delivery->id), 'handle']);
        Http::assertNothingSent();
        $this->travel(2)->minutes();
        app()->call([new DeliverWebhook($delivery->id), 'handle']);
        $this->assertSame(DeliveryStatus::Delivered, $delivery->refresh()->status);

        $delivery->update(['status' => DeliveryStatus::Pending, 'attempts' => 6, 'next_attempt_at' => now()]);
        app()->call([new DeliverWebhook($delivery->id), 'handle']);
        $this->assertSame(DeliveryStatus::Failed, $delivery->refresh()->status);
        Http::assertSentCount(1);
    }

    public function test_manual_retry_does_not_interfere_with_a_running_attempt(): void
    {
        Queue::fake();
        $calendar = $this->calendar();
        $this->bookAsGuest($calendar, self::SLOT);
        $id = WebhookDelivery::query()->sole()->id;

        Http::fake(function () use ($calendar, $id) {
            $this->actingAs($calendar->user)->post("/admin/webhook/deliveries/{$id}/retry")->assertRedirect();
            app()->call([new DeliverWebhook($id), 'handle']);

            return Http::response();
        });
        app()->call([new DeliverWebhook($id), 'handle']);

        Http::assertSentCount(1);
        $this->assertSame([DeliveryStatus::Delivered, 1], [WebhookDelivery::query()->sole()->status, WebhookDelivery::query()->sole()->attempts]);
    }

    public function test_retries_wait_while_the_queue_is_stuck(): void
    {
        Http::fake(['*' => Http::response(status: 500)]);
        $this->bookAsGuest($this->calendar(), self::SLOT);
        $this->travel(61)->seconds();

        Queue::shouldReceive('size')->once()->andReturn(1000);
        Queue::shouldReceive('push')->never();
        $this->artisan('webhooks:retry')->assertSuccessful();
    }

    public function test_test_system_checks_signature_and_ignores_duplicates(): void
    {
        $calendar = $this->calendar(WebhookMode::Test);
        $body = json_encode(['id' => '019b0000-0000-7000-8000-000000000001', 'event' => 'booking.created']);
        $send = fn (string $secret, int $time) => $this->call('POST', "/webhook-sink/{$calendar->id}", server: [
            'HTTP_X-Webhook-Timestamp' => $time,
            'HTTP_X-Webhook-Signature' => WebhookSignature::make($body, $time, $secret),
            'CONTENT_TYPE' => 'application/json',
        ], content: $body);

        $send('чужой ключ', time())->assertUnauthorized();
        $send('secret', time() - 600)->assertUnauthorized();
        $send('secret', time())->assertOk()->assertJson(['duplicate' => false]);
        $send('secret', time())->assertOk()->assertJson(['duplicate' => true]);
        $this->assertDatabaseCount('webhook_receipts', 1);

        config(['booking.webhooks.sink_enabled' => false]);
        $send('secret', time())->assertNotFound();
        $this->post('/webhook-sink/99999999999999999999999')->assertNotFound();
    }

    public function test_settings_and_journal(): void
    {
        Http::fake();
        $calendar = $this->calendar();
        $this->bookAsGuest($calendar, self::SLOT);
        $this->actingAs($calendar->user);

        $this->get('/admin/webhook')->assertInertia(fn ($page) => $page
            ->where('settings.mode', 'custom')->has('deliveries.data', 1));

        $this->put('/admin/webhook', ['mode' => 'custom', 'url' => ''])->assertSessionHasErrors('url');
        $this->put('/admin/webhook', ['mode' => 'custom', 'url' => 'https://127.0.0.1/hook'])->assertSessionHasErrors('url');
        $this->put('/admin/webhook', ['mode' => 'custom', 'url' => 'https://1.1.1.1/hook'])->assertSessionHasNoErrors();
        $this->put('/admin/webhook', ['mode' => 'off'])->assertSessionHasNoErrors();
        $this->assertSame([WebhookMode::Off, 'https://1.1.1.1/hook'], [$calendar->fresh()->webhook_mode, $calendar->fresh()->webhook_url]);

        $this->post('/admin/webhook/secret');
        $this->assertNotSame('secret', $calendar->fresh()->webhook_secret);
        $this->assertStringNotContainsString($calendar->fresh()->webhook_secret, $calendar->fresh()->getRawOriginal('webhook_secret'));
    }

    #[DataProvider('unsafeUrls')]
    public function test_internal_addresses_are_rejected(string $url): void
    {
        $this->expectException(UnsafeUrl::class);
        (new UrlGuard)->inspect($url);
    }

    public function test_cyrillic_domain_is_converted(): void
    {
        $guard = new class extends UrlGuard
        {
            protected function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        };

        $this->assertSame(
            ['url' => 'https://xn--e1afmkfd.xn--p1ai:8443/хук?a=1', 'host' => 'xn--e1afmkfd.xn--p1ai', 'port' => 8443, 'ip' => '93.184.216.34'],
            $guard->inspect('https://пример.рф:8443/хук?a=1'),
        );
    }

    /** @return list<list<string>> */
    public static function unsafeUrls(): array
    {
        return array_map(fn (string $url) => [$url], [
            'https://127.0.0.1/', 'https://localhost/', 'https://10.0.0.1/', 'https://192.168.1.1/', 'https://169.254.169.254/latest/meta-data',
            'https://[::1]/', 'https://[::ffff:127.0.0.1]/', 'https://[fd00::1]/', 'https://0.0.0.0/', 'https://100.64.0.1/', 'https://2130706433/', 'https://224.0.0.1/', 'https://[ff02::1]/', 'https://[2002:7f00:1::]/', 'https://[64:ff9b::a9fe:a9fe]/', 'https://[1.1.1.1]/',
            'http://93.184.216.34/', 'https://user:pass@93.184.216.34/', 'ftp://93.184.216.34/', 'file:///etc/passwd', 'example.com', '',
        ]);
    }
}
