<?php

namespace App\Actions;

use App\Enums\CancelledBy;
use App\Exceptions\BookingRejected;
use App\Models\Booking;
use App\Models\Calendar;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class DeleteAccount
{
    public function __construct(private CancelBooking $cancelBooking) {}

    /**
     * Удаляет человека и всё, что с ним связано. Его предстоящие записи отменяются обычным путём,
     * поэтому места освобождаются, а внешние системы узнают об отмене.
     *
     * @throws BookingRejected
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user) {
            $upcoming = $user->bookings()->active()->where('starts_at', '>', now())->get();

            // Все нужные календари блокируем сразу и в одном порядке, чтобы встречные операции не ждали друг друга.
            Calendar::query()
                ->whereIn('id', $upcoming->pluck('calendar_id')->push($user->calendar?->id)->filter())
                ->orderBy('id')->lockForUpdate()->get();

            // Клиентов нельзя оставить с записью к тому, кого в сервисе больше нет.
            if ($user->calendar?->bookings()->active()->where('ends_at', '>', now())->where('client_id', '!=', $user->id)->exists()) {
                throw BookingRejected::calendarHasBookings();
            }

            $upcoming->each(fn (Booking $booking) => $this->cancelBooking->handle($booking, CancelledBy::Client));

            OtpCode::query()->where('phone', $user->phone)->delete();
            $user->delete();
        });
    }
}
