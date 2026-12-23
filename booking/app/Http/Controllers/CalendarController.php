<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Calendar;
use App\Services\Schedule\Availability;
use App\Support\Timezones;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CalendarController extends Controller
{
    public function show(Request $request, Calendar $calendar, Availability $availability): Response
    {
        return Inertia::render('Calendar', [
            'calendar' => [
                'slug' => $calendar->slug,
                'title' => $calendar->title(),
                'timezone' => $calendar->timezone,
                'timezone_label' => Timezones::label($calendar->timezone),
            ],
            'days' => fn () => $availability->days($calendar),
            'mine' => fn () => $request->user() === null ? [] : $calendar->bookings()->active()
                ->where('client_id', $request->user()->id)
                ->where('starts_at', '>', now())
                ->orderBy('starts_at')
                ->get()
                ->map(fn (Booking $booking) => [
                    'starts_at' => $booking->starts_at->toIso8601ZuluString(),
                    'date' => $booking->starts_at->setTimezone($calendar->timezone)->toDateString(),
                    'time' => $booking->starts_at->setTimezone($calendar->timezone)->format('H:i'),
                ]),
            'booked' => fn () => $request->session()->get('booked'),
        ]);
    }
}
