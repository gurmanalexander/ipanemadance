<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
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

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'business_name' => ['nullable', 'string', 'max:80'],
            'timezone' => ['required', 'timezone'],
        ]);

        DB::transaction(function () use ($request, $data) {
            /** @var User $user */
            $user = $request->user();
            $user->update(Arr::only($data, ['first_name', 'last_name']));
            $user->calendar?->update(Arr::only($data, ['business_name', 'timezone']));
        });

        return back()->with('success', 'Настройки сохранены.');
    }
}
