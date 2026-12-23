<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SaveSchedule;
use App\Http\Controllers\Controller;
use App\Http\Requests\ScheduleRequest;
use App\Models\Calendar;
use App\Models\ScheduleInterval;
use App\Services\Schedule\Availability;
use App\Support\Timezones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ScheduleController extends Controller
{
    public function edit(Request $request, Availability $availability): Response
    {
        /** @var Calendar $calendar */
        $calendar = $request->user()?->calendar;

        return Inertia::render('admin/Schedule', [
            'link' => $calendar->publicUrl(),
            'today' => $calendar->today()->toDateString(),
            'timezone_label' => Timezones::label($calendar->timezone),
            'intervals' => $calendar->intervals->map(fn (ScheduleInterval $interval) => $interval->toForm()),
            'closed_dates' => $calendar->closedDates->pluck('date')->filter(fn (string $date) => $date >= $calendar->today()->toDateString())->values(),
            'outside_count' => $availability->outsideSchedule($calendar)->count(),
            'just_published' => (bool) $request->session()->get('just_published'),
        ]);
    }

    public function update(ScheduleRequest $request, SaveSchedule $saveSchedule, Availability $availability): RedirectResponse
    {
        /** @var Calendar $calendar */
        $calendar = $request->user()?->calendar;
        $isFirstTime = $calendar->slug === null;

        $saveSchedule->handle($calendar, $request->intervals(), $request->closedDates());

        return back()->with($isFirstTime
            ? ['just_published' => true]
            : ['success' => 'Расписание сохранено.'.$availability->outsideNotice($calendar->refresh())]);
    }
}
