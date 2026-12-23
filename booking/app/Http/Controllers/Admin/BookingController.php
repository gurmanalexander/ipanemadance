<?php

namespace App\Http\Controllers\Admin;

use App\Actions\CancelBooking;
use App\Enums\BookingStatus;
use App\Enums\CancelledBy;
use App\Exceptions\BookingRejected;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Calendar;
use App\Services\Schedule\Availability;
use App\Support\Phone;
use App\Support\Timezones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Записи глазами администратора. */
final class BookingController extends Controller
{
    private const array TABS = ['upcoming', 'past', 'cancelled'];

    public function __construct(private readonly Availability $availability) {}

    public function index(Request $request): Response|RedirectResponse
    {
        /** @var Calendar $calendar */
        $calendar = $request->user()?->calendar;

        if ($calendar->slug === null) {
            return redirect()->route('admin.schedule');
        }

        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'upcoming';

        $page = $calendar->bookings()
            ->when($tab === 'upcoming', fn ($query) => $query->active()->where('ends_at', '>', now())->orderBy('starts_at'))
            ->when($tab === 'past', fn ($query) => $query->active()->where('ends_at', '<=', now())->orderByDesc('starts_at'))
            ->when($tab === 'cancelled', fn ($query) => $query->where('status', BookingStatus::Cancelled)->orderByDesc('starts_at'))
            ->orderBy('created_at')
            ->paginate(100)
            ->withQueryString();

        return Inertia::render('admin/Bookings', [
            'tab' => $tab,
            'link' => $calendar->publicUrl(),
            'timezone_label' => Timezones::label($calendar->timezone),
            'slots' => $this->groupBySlot($calendar, $page->getCollection()),
            'pages' => ['current' => $page->currentPage(), 'last' => $page->lastPage()],
        ]);
    }

    public function destroy(Booking $booking, CancelBooking $cancelBooking): RedirectResponse
    {
        Gate::authorize('cancelAsAdministrator', $booking);

        try {
            $cancelBooking->handle($booking, CancelledBy::Administrator);
        } catch (BookingRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Запись отменена. Предупредите клиента: сервис пока не отправляет уведомлений.');
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return array<int, array<string, mixed>>
     */
    private function groupBySlot(Calendar $calendar, Collection $bookings): array
    {
        // Занятость считаем отдельно: на странице может быть только часть участников группы.
        $taken = $calendar->bookings()->active()
            ->whereIn('starts_at', $bookings->pluck('starts_at')->unique())
            ->selectRaw('starts_at, count(*) as total')
            ->groupBy('starts_at')
            ->get()
            ->mapWithKeys(fn (Booking $row) => [$row->starts_at->getTimestamp() => (int) $row->getAttribute('total')]);

        return $bookings
            ->groupBy(fn (Booking $booking) => $booking->starts_at->getTimestamp().$booking->format->value)
            ->map(function (Collection $group) use ($calendar, $taken) {
                /** @var Booking $first */
                $first = $group->first();
                $start = $first->starts_at->setTimezone($calendar->timezone);
                $slot = $this->availability->slotAt($calendar, $first->starts_at);

                return [
                    'date' => $start->toDateString(),
                    'time' => $start->format('H:i'),
                    'end_time' => $first->ends_at->setTimezone($calendar->timezone)->format('H:i'),
                    'format' => $first->format->value,
                    'taken' => $taken[$first->starts_at->getTimestamp()] ?? 0,
                    'capacity' => $slot?->capacity,
                    'outside_schedule' => $slot === null && $first->starts_at->isFuture(),
                    'bookings' => $group->map(fn (Booking $booking) => [
                        'id' => $booking->id,
                        'name' => "{$booking->first_name} {$booking->last_name}",
                        'phone' => $booking->phone,
                        'phone_label' => Phone::format($booking->phone),
                        'cancelled_by' => $booking->cancelled_by?->value,
                        'cancellable' => $booking->isCancellable(),
                    ])->values(),
                ];
            })
            ->values()
            ->all();
    }
}
