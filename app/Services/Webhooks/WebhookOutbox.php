<?php

namespace App\Services\Webhooks;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEvent;
use App\Enums\WebhookMode;
use App\Jobs\DeliverWebhook;
use App\Models\Booking;
use App\Models\Calendar;
use App\Models\WebhookDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class WebhookOutbox
{
    /** Вызывается внутри транзакции записи: событие либо сохраняется вместе с ней, либо не появляется вовсе. */
    public function record(Calendar $calendar, Booking $booking, WebhookEvent $event): void
    {
        // Отправка выключена. Но если о создании записи уже есть событие, без отмены внешняя система
        // после включения считала бы эту запись действующей.
        if ($calendar->webhook_mode === WebhookMode::Off && ! WebhookDelivery::query()->where('booking_id', $booking->id)->exists()) {
            return;
        }

        $id = (string) Str::uuid7();

        $delivery = WebhookDelivery::query()->create([
            'id' => $id,
            'calendar_id' => $calendar->id,
            'booking_id' => $booking->id,
            'event' => $event,
            'payload' => $this->payload($id, $event, $calendar, $booking),
            'status' => DeliveryStatus::Pending,
            'next_attempt_at' => now(),
        ]);

        DeliverWebhook::dispatch($delivery->id)->afterCommit();
    }

    /** @return array<string, mixed> */
    private function payload(string $id, WebhookEvent $event, Calendar $calendar, Booking $booking): array
    {
        $local = fn (CarbonImmutable $time) => $time->setTimezone($calendar->timezone)->toIso8601String();

        return [
            'id' => $id,
            'event' => $event->value,
            'created_at' => now()->toIso8601ZuluString(),
            'data' => [
                'booking' => [
                    'id' => $booking->id,
                    'status' => $booking->status->value,
                    'format' => $booking->format->value,
                    'starts_at' => $local($booking->starts_at),
                    'ends_at' => $local($booking->ends_at),
                    'timezone' => $calendar->timezone,
                    'cancelled_at' => $booking->cancelled_at?->toIso8601ZuluString(),
                    'cancelled_by' => $booking->cancelled_by?->value,
                ],
                'client' => [
                    'first_name' => $booking->first_name,
                    'last_name' => $booking->last_name,
                    'phone' => $booking->phone,
                ],
                'calendar' => [
                    'id' => $calendar->slug,
                    'title' => $calendar->title(),
                ],
            ],
        ];
    }
}
