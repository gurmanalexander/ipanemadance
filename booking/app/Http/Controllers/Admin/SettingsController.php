<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Schedule\Availability;
use App\Support\Phone;
use App\Support\Timezones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class SettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('admin/Settings', [
            'profile' => [
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'phone_label' => Phone::format($user->phone),
                'business_name' => $user->calendar?->business_name,
                'timezone' => $user->calendar?->timezone,
            ],
            'timezones' => Timezones::options(),
        ]);
    }

    public function update(Request $request, Availability $availability): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'business_name' => ['nullable', 'string', 'max:80'],
            'timezone' => ['required', 'timezone'],
        ]);

        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($user, $data) {
            $user->update(['first_name' => $data['first_name'], 'last_name' => $data['last_name'] ?? null]);
            $user->calendar?->update(Arr::only($data, ['business_name', 'timezone']));
        });

        // После смены пояса записи остаются на тот же момент и могут выпасть из расписания.
        $notice = $user->calendar ? $availability->conflictsNotice($user->calendar->refresh()) : '';

        return back()->with('success', 'Настройки сохранены.'.$notice);
    }
}
