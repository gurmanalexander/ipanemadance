<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\WebhookSinkController;
use App\Http\Middleware\EnsureAdministrator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'Home')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login/code', [LoginController::class, 'sendCode'])->middleware('throttle:forms')->name('login.code');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:forms')->name('login.store');
});
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

Route::get('/register', [RegistrationController::class, 'create'])->name('register');
Route::post('/register/code', [RegistrationController::class, 'sendCode'])->middleware('throttle:forms')->name('register.code');
Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:forms')->name('register.store');

Route::get('/c/{calendar:slug}', [CalendarController::class, 'show'])->name('calendar.show');
Route::post('/c/{calendar:slug}/code', [BookingController::class, 'sendCode'])->middleware('throttle:forms')->name('booking.code');
Route::post('/c/{calendar:slug}/bookings', [BookingController::class, 'store'])->middleware('throttle:forms')->name('booking.store');

Route::get('/help/{audience?}', fn (Request $request, ?string $audience = null) => Inertia::render('Help', [
    'audience' => $audience ?? ($request->user()?->isAdministrator() ? 'admin' : 'client'),
]))->whereIn('audience', ['client', 'admin'])->name('help');
Route::get('/privacy', fn () => Inertia::render('Privacy', [
    'operator' => config('booking.operator'),
    'journal_days' => config('booking.journal_days'),
]))->name('privacy');
Route::get('/health', HealthController::class)->withoutMiddleware('web')->name('health');

Route::middleware('auth')->group(function () {
    Route::delete('/account', [AccountController::class, 'destroy'])->name('account.destroy');
    Route::get('/my', [BookingController::class, 'index'])->name('my.bookings');
    Route::delete('/my/bookings/{booking}', [BookingController::class, 'destroy'])->name('my.bookings.destroy');

    Route::middleware(EnsureAdministrator::class)->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [Admin\BookingController::class, 'index'])->name('bookings');
        Route::delete('/bookings/{booking}', [Admin\BookingController::class, 'destroy'])->name('bookings.destroy');

        Route::get('/schedule', [Admin\ScheduleController::class, 'edit'])->name('schedule');
        Route::put('/schedule', [Admin\ScheduleController::class, 'update'])->name('schedule.update');

        Route::get('/webhook', [Admin\WebhookController::class, 'edit'])->name('webhook');
        Route::put('/webhook', [Admin\WebhookController::class, 'update'])->middleware('throttle:forms')->name('webhook.update');
        Route::post('/webhook/secret', [Admin\WebhookController::class, 'rotateSecret'])->name('webhook.secret');
        Route::post('/webhook/deliveries/{delivery}/retry', [Admin\WebhookController::class, 'retry'])
            ->whereUuid('delivery')->middleware('throttle:forms')->name('webhook.retry');

        Route::get('/settings', [Admin\SettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
    });
});

Route::post('/webhook-sink/{calendar}', WebhookSinkController::class)->where('calendar', '[0-9]{1,18}')->name('webhook-sink');
