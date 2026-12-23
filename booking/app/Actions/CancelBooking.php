<?php

namespace App\Actions;

use App\Enums\BookingStatus;
use App\Enums\CancelledBy;
use App\Enums\WebhookEvent;
use App\Exceptions\BookingRejected;
use App\Jobs\NotifyClientOfCancellation;
use App\Models\Booking;
use App\Models\Calendar;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TestSmsSender;
use App\Services\Webhooks\WebhookOutbox;
use Illuminate\Support\Facades\DB;

final readonly class CancelBooking
{
    public function __construct(private WebhookOutbox $outbox, private SmsSender $sms) {}

    /**
     * Повторная отмена ничего не меняет и не отправляет второе событие.
     *
     * @return bool false, если запись уже была отменена раньше
     *
     * @throws BookingRejected
     */
    public function handle(Booking $booking, CancelledBy $by): bool
    {
        return DB::transaction(function () use ($booking, $by): bool {
            // Тот же порядок блокировок, что и при записи: календарь, затем запись.
            $calendar = Calendar::query()->lockForUpdate()->findOrFail($booking->calendar_id);
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if (! $booking->isActive()) {
                return false;
            }

            if (! $booking->isCancellable()) {
                throw BookingRejected::alreadyStarted();
            }

            $booking->update([
                'status' => BookingStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $by,
            ]);

            $this->outbox->record($calendar, $booking, WebhookEvent::BookingCancelled);

            // Свою отмену клиент видит сам, а об отмене администратором его нужно предупредить.
            if ($by === CancelledBy::Administrator && ! $this->sms instanceof TestSmsSender) {
                dispatch(NotifyClientOfCancellation::about($calendar, $booking))->afterCommit();
            }

            return true;
        });
    }
}
