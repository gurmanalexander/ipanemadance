<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\Otp\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Login');
    }

    public function sendCode(LoginRequest $request, OtpService $otp): RedirectResponse
    {
        $otp->send($request->phone(), $request->ip());

        return back();
    }

    public function store(LoginRequest $request, OtpService $otp): RedirectResponse
    {
        $otp->verify($request->phone(), $request->string('code')->toString());

        // Сообщаем об отсутствии аккаунта только владельцу номера, то есть после проверки кода.
        $user = User::query()->where('phone', $request->phone())->first()
            ?? throw ValidationException::withMessages(['phone' => 'С этим номером ещё нет аккаунта.']);

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route($user->isAdministrator() ? 'admin.bookings' : 'my.bookings'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Стирает зашифрованную историю: кнопка «Назад» не покажет чужие записи.
        Inertia::clearHistory();

        return $request->boolean('stay') ? back() : redirect()->route('home');
    }
}
