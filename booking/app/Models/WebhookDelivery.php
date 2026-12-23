<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Событие и состояние его доставки (outbox). Создаётся в одной транзакции с изменением записи.
 *
 * @property string $id
 * @property int $calendar_id
 * @property string $booking_id
 * @property WebhookEvent $event
 * @property array<string, mixed> $payload
 * @property string|null $url
 * @property DeliveryStatus $status
 * @property int $attempts
 * @property CarbonImmutable|null $next_attempt_at
 * @property int|null $response_status
 * @property string|null $error
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable $created_at
 * @property-read Calendar $calendar
 */
#[Fillable(['id', 'calendar_id', 'booking_id', 'event', 'payload', 'url', 'status', 'attempts', 'next_attempt_at', 'response_status', 'error', 'delivered_at'])]
class WebhookDelivery extends Model
{
    use HasUuids, MassPrunable;

    protected function casts(): array
    {
        return [
            'event' => WebhookEvent::class,
            'status' => DeliveryStatus::class,
            'payload' => 'array',
            'next_attempt_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()
            ->where('status', '!=', DeliveryStatus::Pending)
            ->where('created_at', '<', now()->subDays((int) config('booking.journal_days')));
    }

    /** @return BelongsTo<Calendar, $this> */
    public function calendar(): BelongsTo
    {
        return $this->belongsTo(Calendar::class);
    }
}
