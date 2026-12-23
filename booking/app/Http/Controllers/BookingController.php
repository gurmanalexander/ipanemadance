<?php

namespace App\Http\Controllers;

use App\Actions\BookSlot;
use App\Actions\CancelBooking;
use App\Enums\CancelledBy;
use App\Exceptions\BookingRejected;
use App\Http\Requests\BookingRequest;
use App\Models\Booking;
use App\Models\Calendar;
use App\Models\User;
use App\Services\Otp\OtpService;
use App\Support\Timezones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Записи глазами клиента. */
final class BookingController extends Controller
{
    public function sendCode(BookingRequest $request, Calendar $calendar, OtpService $otp): RedirectResponse
    {
        $otp->send($request->phone(), $request->ip());

        return back();
    }

    public function store(BookingRequest $request, Calendar $calendar, OtpService $otp, BookSlot $bookSlot): RedirectResponse
    {
        /** @var User $client */
        $client = $request->confirmsPhone() ? $this->confirmClient($request, $otp) : $request->user();

        try {
            $booking = $bookSlot->handle(
                $calendar,
                $client,
                $request->startsAt(),
                $request->validated('first_name'),
                $request->validated('last_name'),
            );
        } catch (BookingRejected $e) {
            // Клиент уже вошёл, поэтому для другого времени новый код не понадобится.
            return back()->withErrors(['slot' => $e->getMessage()]);
        }

        return redirect()->route('calendar.show', $calendar->slug)->with('booked', $this->present($booking));
    }

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $bookings = $user->bookings()->with('calendar.user');

        return Inertia::render('MyBookings', [
            'upcoming' => (clone $bookings)->active()->where('ends_at', '>', now())->orderBy('starts_at')->get()
                ->map($this->present(...)),
            'history' => (clone $bookings)
                ->where(fn ($query) => $query->where('status', 'cancelled')->orWhere('ends_at', '<=', now()))
                ->orderByDesc('starts_at')
                ->paginate(20)
                ->through($this->present(...)),
        ]);
    }

    public function destroy(Booking $booking, CancelBooking $cancelBooking): RedirectResponse
    {
        Gate::authorize('cancelAsClient', $booking);

        try {
            $cancelBooking->handle($booking, CancelledBy::Client);
        } catch (BookingRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Запись отменена, место освободилось.');
    }

    private function confirmClient(BookingRequest $request, OtpService $otp): User
    {
        $otp->verify($request->phone(), $request->string('code')->toString());

        $client = User::query()->createOrFirst(
            ['phone' => $request->phone()],
            $request->safe(['first_name', 'last_name']),
        );

        Auth::login($client, remember: true);
        $request->session()->regenerate();

        return $client;
    }

    /** @return array<string, mixed> */
    private function present(Booking $booking): array
    {
        $calendar = $booking->calendar;
        $start = $booking->starts_at->setTimezone($calendar->timezone);

        return [
            'id' => $booking->id,
            'starts_at' => $booking->starts_at->toIso8601ZuluString(),
            'title' => $calendar->title(),
            'slug' => $calendar->slug,
            'date' => $start->toDateString(),
            'time' => $start->format('H:i'),
            'end_time' => $booking->ends_at->setTimezone($calendar->timezone)->format('H:i'),
            'timezone' => $calendar->timezone,
            'timezone_label' => Timezones::label($calendar->timezone),
            'format' => $booking->format->value,
            'status' => $booking->status->value,
            'cancelled_by' => $booking->cancelled_by?->value,
            'cancellable' => $booking->isCancellable(),
        ];
    }
}
