<?php

namespace App\Models;

use App\Enums\BookingFormat;
use App\Enums\BookingStatus;
use App\Enums\CancelledBy;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property int $calendar_id
 * @property int $client_id
 * @property string $first_name Имя на момент записи: профиль клиента от него не меняется.
 * @property string|null $last_name
 * @property string $phone
 * @property BookingFormat $format
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property BookingStatus $status
 * @property CarbonImmutable|null $cancelled_at
 * @property CancelledBy|null $cancelled_by
 * @property-read Calendar $calendar
 * @property-read User $client
 */
#[Fillable(['calendar_id', 'client_id', 'first_name', 'last_name', 'phone', 'format', 'starts_at', 'ends_at', 'status', 'cancelled_at', 'cancelled_by'])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'format' => BookingFormat::class,
            'status' => BookingStatus::class,
            'cancelled_by' => CancelledBy::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Calendar, $this> */
    public function calendar(): BelongsTo
    {
        return $this->belongsTo(Calendar::class);
    }

    /** @return BelongsTo<User, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    /** @param Builder<Booking> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', BookingStatus::Active);
    }

    /**
     * Записи, которые пересекаются с промежутком хотя бы на минуту.
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }

    public function isActive(): bool
    {
        return $this->status === BookingStatus::Active;
    }

    public function isCancellable(): bool
    {
        return $this->isActive() && $this->starts_at->isFuture();
    }

    /** Имя, указанное при записи. Оно может отличаться от имени в аккаунте. */
    public function clientName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }
}
