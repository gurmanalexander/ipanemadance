<?php

namespace App\Http\Controllers;

use App\Actions\DeleteAccount;
use App\Exceptions\BookingRejected;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class AccountController extends Controller
{
    public function destroy(Request $request, DeleteAccount $deleteAccount): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $deleteAccount->handle($user);
        } catch (BookingRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        // Не logout(): он сохраняет пользователя, чтобы сменить токен, а строки уже нет.
        Auth::guard('web')->forgetUser();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Аккаунт и данные удалены.');
    }
}
