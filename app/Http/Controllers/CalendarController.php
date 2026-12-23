<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Calendar;
use App\Services\Otp\VerifiedPhone;
use App\Services\Schedule\Availability;
use App\Support\Phone;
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
            // Записи к другим администраторам: предупредим, если время совпадёт.
            'elsewhere' => fn () => $request->user() === null ? [] : $request->user()->bookings()->active()
                ->with('calendar.user')
                ->where('calendar_id', '!=', $calendar->id)
                ->where('ends_at', '>', now())
                ->get()
                ->map(fn (Booking $booking) => [
                    'starts_at' => $booking->starts_at->toIso8601ZuluString(),
                    'ends_at' => $booking->ends_at->toIso8601ZuluString(),
                    'title' => $booking->calendar->title(),
                ]),
            'verified_phone' => fn () => $request->user() === null && ($phone = VerifiedPhone::get($request)) !== null ? Phone::format($phone) : null,
            'booked' => fn () => $request->session()->get('booked'),
        ]);
    }
}
