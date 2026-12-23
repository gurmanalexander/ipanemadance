<?php

namespace App\Models;

use App\Enums\WebhookMode;
use Carbon\CarbonImmutable;
use Database\Factories\CalendarFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $business_name
 * @property string|null $slug
 * @property string $timezone
 * @property WebhookMode $webhook_mode
 * @property string|null $webhook_url
 * @property string $webhook_secret
 * @property-read User $user
 * @property-read Collection<int, ScheduleInterval> $intervals
 * @property-read Collection<int, ClosedDate> $closedDates
 */
#[Fillable(['user_id', 'business_name', 'slug', 'timezone', 'webhook_mode', 'webhook_url', 'webhook_secret'])]
#[Hidden(['webhook_secret'])]
class Calendar extends Model
{
    /** @use HasFactory<CalendarFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'webhook_mode' => WebhookMode::class,
            'webhook_secret' => 'encrypted',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ScheduleInterval, $this> */
    public function intervals(): HasMany
    {
        return $this->hasMany(ScheduleInterval::class)->orderBy('weekday')->orderBy('starts_at');
    }

    /** @return HasMany<ClosedDate, $this> */
    public function closedDates(): HasMany
    {
        return $this->hasMany(ClosedDate::class)->orderBy('date');
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    /** Название бизнеса необязательно: без него календарь называется именем владельца. */
    public function title(): string
    {
        return $this->business_name ?: $this->user->fullName();
    }

    public function publicUrl(): ?string
    {
        return $this->slug === null ? null : route('calendar.show', $this->slug);
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone)->startOfDay();
    }
}
