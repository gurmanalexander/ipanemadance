<?php

namespace App\Services\Otp;

use Illuminate\Http\Request;

/**
 * Номер, который человек уже подтвердил в этой сессии, но аккаунта с ним ещё нет.
 * Нужен, чтобы при переходе от входа к регистрации не спрашивать код второй раз.
 */
final class VerifiedPhone
{
    private const string KEY = 'verified_phone';

    private const int MINUTES = 30;

    public static function remember(Request $request, string $phone): void
    {
        $request->session()->put(self::KEY, ['phone' => $phone, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()]);
    }

    public static function get(Request $request): ?string
    {
        // Вошедший человек подтвердил свой номер при входе.
        if ($request->user() !== null) {
            return $request->user()->phone;
        }

        $saved = $request->session()->get(self::KEY);

        return is_array($saved) && $saved['until'] > now()->getTimestamp() ? $saved['phone'] : null;
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
