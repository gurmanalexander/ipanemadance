<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\WebhookEvent;
use App\Exceptions\BookingRejected;
use App\Models\Booking;
use App\Models\Calendar;
use App\Models\User;
use App\Services\Schedule\Availability;
use App\Services\Webhooks\WebhookOutbox;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class BookSlot
{
    public function __construct(private Availability $availability, private WebhookOutbox $outbox) {}

    /**
     * Блокировка строки календаря выстраивает одновременные записи в очередь: пока одна транзакция
     * считает места и создаёт запись, остальные ждут и затем видят уже её результат.
     * Правка расписания берёт ту же блокировку.
     *
     * @throws BookingRejected
     */
    public function handle(Calendar $calendar, User $client, CarbonImmutable $startsAt, string $firstName, ?string $lastName = null): Booking
    {
        return DB::transaction(function () use ($calendar, $client, $startsAt, $firstName, $lastName) {
            $calendar = Calendar::query()->lockForUpdate()->findOrFail($calendar->id);

            $slot = $this->availability->bookableSlot($calendar, $startsAt) ?? throw BookingRejected::unavailable();

            $taken = $calendar->bookings()->active()->overlapping($slot->startsAt, $slot->endsAt)->get(['id', 'client_id']);

            if ($taken->contains('client_id', $client->id)) {
                throw BookingRejected::duplicate();
            }

            if ($taken->count() >= $slot->capacity) {
                throw BookingRejected::full();
            }

            $limit = (int) config('booking.max_active_per_client');
            $upcoming = $calendar->bookings()->active()->where('client_id', $client->id)->where('starts_at', '>', now())->count();

            if ($upcoming >= $limit) {
                throw BookingRejected::limit($limit);
            }

            $booking = $calendar->bookings()->create([
                'client_id' => $client->id,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone' => $client->phone,
                'format' => $slot->format,
                'starts_at' => $slot->startsAt,
                'ends_at' => $slot->endsAt,
                'status' => BookingStatus::Active,
            ]);

            $this->outbox->record($calendar, $booking, WebhookEvent::BookingCreated);

            return $booking;
        });
    }
}
