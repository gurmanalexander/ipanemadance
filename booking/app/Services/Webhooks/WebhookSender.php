<?php

namespace App\Services\Webhooks;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookMode;
use App\Models\Calendar;
use App\Models\WebhookDelivery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final readonly class WebhookSender
{
    public function __construct(private UrlGuard $guard) {}

    /** Делает одну попытку. Следующую, если она нужна, запустит планировщик. */
    public function attempt(string $deliveryId): void
    {
        if (! $this->claim($deliveryId)) {
            return;
        }

        $delivery = WebhookDelivery::query()->with('calendar')->findOrFail($deliveryId);

        try {
            [$url, $options] = $this->target($delivery->calendar);
        } catch (UnsafeUrl $e) {
            // Повторы не помогут, пока администратор не исправит адрес.
            $this->finish($delivery, DeliveryStatus::Failed, error: $e->getMessage());

            return;
        }

        $delivery->url = $url;
        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $timestamp = time();

        try {
            $response = Http::withHeaders([
                'X-Webhook-Id' => $delivery->id,
                'X-Webhook-Event' => $delivery->event->value,
                'X-Webhook-Timestamp' => (string) $timestamp,
                'X-Webhook-Signature' => WebhookSignature::make($body, $timestamp, $delivery->calendar->webhook_secret),
            ])
                ->withUserAgent('Okoshko-Webhook/1.0')
                ->timeout((int) config('booking.webhooks.timeout_seconds'))
                ->withOptions(['allow_redirects' => false, ...$options])
                ->withBody($body, 'application/json')
                ->post($url);
        } catch (ConnectionException) {
            $this->retryLater($delivery, null, 'Нет ответа от внешней системы');

            return;
        }

        $response->successful()
            ? $this->finish($delivery, DeliveryStatus::Delivered, $response->status())
            : $this->retryLater($delivery, $response->status(), "Внешняя система ответила кодом {$response->status()}");
    }

    /**
     * Попытку забирает ровно один обработчик. Срок аренды — 2 минуты: если процесс упадёт
     * посреди отправки, событие не зависнет, его подберёт планировщик.
     */
    private function claim(string $deliveryId): bool
    {
        return WebhookDelivery::query()
            ->whereKey($deliveryId)
            ->where('status', DeliveryStatus::Pending)
            ->where('next_attempt_at', '<=', now())
            ->update(['attempts' => DB::raw('attempts + 1'), 'next_attempt_at' => now()->addMinutes(2)]) === 1;
    }

    /**
     * @return array{string, array<string, mixed>}
     *
     * @throws UnsafeUrl
     */
    private function target(Calendar $calendar): array
    {
        // Адрес тестовой системы задан в настройках сервера, пользователь на него не влияет.
        if ($calendar->webhook_mode === WebhookMode::Test && config('booking.webhooks.sink_enabled')) {
            return [rtrim((string) config('booking.webhooks.sink_url'), '/').route('webhook-sink', $calendar, absolute: false), []];
        }

        if ($calendar->webhook_mode !== WebhookMode::Custom || $calendar->webhook_url === null) {
            throw new UnsafeUrl('Отправка событий отключена');
        }

        ['host' => $host, 'port' => $port, 'ip' => $ip] = $this->guard->inspect($calendar->webhook_url);
        $address = str_contains($ip, ':') ? "[{$ip}]" : $ip;

        return [$calendar->webhook_url, ['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]]]];
    }

    private function retryLater(WebhookDelivery $delivery, ?int $status, string $error): void
    {
        $backoff = config('booking.webhooks.backoff_minutes');
        $delay = $backoff[$delivery->attempts - 1] ?? null;

        if ($delay === null) {
            $this->finish($delivery, DeliveryStatus::Failed, $status, $error);

            return;
        }

        $delivery->fill([
            'next_attempt_at' => now()->addMinutes($delay),
            'response_status' => $status,
            'error' => $error,
        ])->save();
    }

    private function finish(WebhookDelivery $delivery, DeliveryStatus $result, ?int $status = null, ?string $error = null): void
    {
        $delivery->fill([
            'status' => $result,
            'next_attempt_at' => null,
            'response_status' => $status,
            'error' => $error,
            'delivered_at' => $result === DeliveryStatus::Delivered ? now() : null,
        ])->save();
    }
}
