<?php

namespace App\Http\Controllers;

use App\Actions\BookSlot;
use App\Actions\CancelBooking;
use App\Enums\BookingStatus;
use App\Enums\CancelledBy;
use App\Exceptions\BookingRejected;
use App\Http\Requests\BookingRequest;
use App\Models\Booking;
use App\Models\Calendar;
use App\Models\User;
use App\Services\Otp\OtpService;
use App\Services\Otp\VerifiedPhone;
use App\Support\Timezones;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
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
        // Экран показывал одного человека, а в соседней вкладке уже вошёл другой.
        if (! $request->confirmsPhone() && $request->filled('account') && $request->phoneOf('account') !== $request->user()?->phone) {
            return back()->withErrors(['slot' => 'Вы вошли под другим номером. Проверьте имя и выберите время ещё раз.']);
        }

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
            // Сообщение об отмене клиенту не приходит, поэтому до начала записи показываем её на видном месте.
            'dropped' => $this->droppedByAdmin(clone $bookings)->orderBy('starts_at')->get()->map($this->present(...)),
            'places' => Calendar::query()->with('user')
                ->whereIn('id', $user->bookings()->select('calendar_id'))
                ->get()
                ->map(fn (Calendar $calendar) => ['slug' => $calendar->slug, 'title' => $calendar->title()])
                ->sortBy('title')
                ->values(),
            'history' => (clone $bookings)
                ->where(fn (Builder $query) => $query->where('status', BookingStatus::Cancelled)->orWhere('ends_at', '<=', now()))
                ->whereNotIn('id', $this->droppedByAdmin($user->bookings())->select('id'))
                ->orderByDesc('starts_at')
                ->paginate(20)
                ->through($this->present(...)),
        ]);
    }

    public function destroy(Booking $booking, CancelBooking $cancelBooking): RedirectResponse
    {
        Gate::authorize('cancelAsClient', $booking);

        try {
            $isCancelled = $cancelBooking->handle($booking, CancelledBy::Client);
        } catch (BookingRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $isCancelled ? 'Запись отменена, место освободилось.' : 'Эта запись уже отменена.');
    }

    /**
     * @param  HasMany<Booking, User>  $bookings
     * @return HasMany<Booking, User>
     */
    private function droppedByAdmin(HasMany $bookings): HasMany
    {
        return $bookings->where('status', BookingStatus::Cancelled)->where('cancelled_by', CancelledBy::Administrator)->where('starts_at', '>', now())
            // Клиент уже записался к тому же администратору снова: напоминать больше не о чем.
            ->whereNotExists(fn (QueryBuilder $query) => $query
                ->from('bookings as newer')
                ->whereColumn('newer.client_id', 'bookings.client_id')
                ->whereColumn('newer.calendar_id', 'bookings.calendar_id')
                ->whereColumn('newer.created_at', '>=', 'bookings.cancelled_at')
                ->where('newer.status', BookingStatus::Active));
    }

    private function confirmClient(BookingRequest $request, OtpService $otp): User
    {
        if (! $request->phoneIsVerified()) {
            $otp->verify($request->phone(), $request->string('code')->toString());
        }

        $client = User::query()->createOrFirst(
            ['phone' => $request->phone()],
            $request->safe(['first_name', 'last_name']),
        );

        VerifiedPhone::forget($request);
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
