<?php

namespace App\Services\Webhooks;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookMode;
use App\Jobs\DeliverWebhook;
use App\Models\Calendar;
use App\Models\WebhookDelivery;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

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
            $this->send($delivery);
        } catch (Throwable $e) {
            // Любой сбой должен быть виден в журнале и не должен повторяться бесконечно.
            report($e);
            $this->retryLater($delivery, null, 'Не удалось отправить событие');
        }

        $this->releaseNext($delivery);
    }

    private function send(WebhookDelivery $delivery): void
    {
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
                // Тело ответа не нужно: не храним его, каким бы большим оно ни было.
                ->withOptions(['allow_redirects' => false, 'sink' => '/dev/null', ...$options])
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
     *
     * События одной записи уходят по порядку: иначе отмена могла бы прийти раньше создания.
     */
    private function claim(string $deliveryId): bool
    {
        $due = fn () => WebhookDelivery::query()
            ->whereKey($deliveryId)
            ->where('status', DeliveryStatus::Pending)
            ->where('next_attempt_at', '<=', now());

        // Процесс упал на последней попытке: больше не пробуем.
        $due()->where('attempts', '>=', $this->maxAttempts())->update([
            'status' => DeliveryStatus::Failed, 'next_attempt_at' => null, 'error' => 'Отправка прервалась',
        ]);

        return $due()
            ->whereNotExists(fn (Builder $query) => $query
                ->from('webhook_deliveries as earlier')
                ->whereColumn('earlier.booking_id', 'webhook_deliveries.booking_id')
                ->whereColumn('earlier.id', '<', 'webhook_deliveries.id')
                ->where('earlier.status', DeliveryStatus::Pending))
            ->update([
                'attempts' => DB::raw('attempts + 1'),
                'next_attempt_at' => now()->addMinutes(2),
                'error' => null,
                'response_status' => null,
            ]) === 1;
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

        ['url' => $url, 'host' => $host, 'port' => $port, 'ip' => $ip] = $this->guard->inspect($calendar->webhook_url);
        $address = str_contains($ip, ':') ? "[{$ip}]" : $ip;

        // Без прокси: иначе имя определял бы он, и проверенный IP ни на что бы не влиял.
        return [$url, ['proxy' => '', 'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]]]];
    }

    private function retryLater(WebhookDelivery $delivery, ?int $status, string $error): void
    {
        $backoff = config('booking.webhooks.backoff_minutes');
        $delay = $backoff[$delivery->attempts - 1] ?? null;

        if ($delay === null) {
            $this->finish($delivery, DeliveryStatus::Failed, $status, $error);

            return;
        }

        $this->save($delivery, [
            'next_attempt_at' => now()->addMinutes($delay),
            'response_status' => $status,
            'error' => $error,
        ]);
    }

    private function finish(WebhookDelivery $delivery, DeliveryStatus $result, ?int $status = null, ?string $error = null): void
    {
        $this->save($delivery, [
            'status' => $result,
            'next_attempt_at' => null,
            'response_status' => $status,
            'error' => $error,
            'delivered_at' => $result === DeliveryStatus::Delivered ? now() : null,
        ]);
    }

    /**
     * Записывает итог, только если попытка всё ещё наша: пока мы ждали ответа, срок аренды мог истечь.
     *
     * @param  array<string, mixed>  $values
     */
    private function save(WebhookDelivery $delivery, array $values): void
    {
        WebhookDelivery::query()
            ->whereKey($delivery->id)
            ->where('status', DeliveryStatus::Pending)
            ->where('attempts', $delivery->attempts)
            ->update(['url' => $delivery->url, ...$values]);
    }

    /** Следующее событие той же записи ждало этого: отправляем его сразу, а не через минуту. */
    private function releaseNext(WebhookDelivery $delivery): void
    {
        if ($delivery->refresh()->status === DeliveryStatus::Pending) {
            return;
        }

        $next = WebhookDelivery::query()
            ->where('booking_id', $delivery->booking_id)
            ->where('id', '>', $delivery->id)
            ->where('status', DeliveryStatus::Pending)
            ->oldest('id')
            ->value('id');

        if ($next !== null) {
            DeliverWebhook::dispatch($next);
        }
    }

    private function maxAttempts(): int
    {
        return count(config('booking.webhooks.backoff_minutes')) + 1;
    }
}
