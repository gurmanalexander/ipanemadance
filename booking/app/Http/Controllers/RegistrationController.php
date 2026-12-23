<?php

namespace App\Http\Controllers;

use App\Enums\WebhookMode;
use App\Http\Requests\RegistrationRequest;
use App\Models\Calendar;
use App\Models\User;
use App\Services\Otp\OtpService;
use App\Services\Otp\VerifiedPhone;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class RegistrationController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if ($request->user()?->isAdministrator()) {
            return redirect()->route('admin.bookings');
        }

        $phone = VerifiedPhone::get($request);

        return Inertia::render('Register', ['verified_phone' => $phone === null ? null : Phone::format($phone)]);
    }

    public function sendCode(RegistrationRequest $request, OtpService $otp): RedirectResponse
    {
        $otp->send($request->phone(), $request->ip());

        return back();
    }

    public function store(RegistrationRequest $request, OtpService $otp): RedirectResponse
    {
        if (! $request->phoneIsVerified()) {
            $otp->verify($request->phone(), $request->string('code')->toString());
        }

        $user = DB::transaction(function () use ($request) {
            // Номер мог уже записываться как клиент. Тогда аккаунт остаётся прежним и получает календарь.
            $user = User::query()->createOrFirst(
                ['phone' => $request->phone()],
                $request->safe(['first_name', 'last_name']),
            );

            // У администратора всё остаётся как было, а клиент, который заводит календарь, назвал себя заново.
            if (! $user->isAdministrator()) {
                $user->update(['first_name' => $request->validated('first_name'), 'last_name' => $request->validated('last_name')]);
            }

            Calendar::query()->createOrFirst(['user_id' => $user->id], [
                'business_name' => $request->validated('business_name'),
                'timezone' => $request->timezone(),
                'webhook_mode' => config('booking.webhooks.sink_enabled') ? WebhookMode::Test : WebhookMode::Off,
                'webhook_secret' => Str::random(40),
            ]);

            return $user;
        });

        VerifiedPhone::forget($request);
        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route($user->refresh()->calendar?->slug === null ? 'admin.schedule' : 'admin.bookings');
    }
}
