<?php

namespace App\Providers;

use App\Services\Otp\HttpCodeSender;
use App\Services\Otp\LogCodeSender;
use App\Services\Otp\OtpService;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OtpService::class, function () {
            $driver = config('booking.otp.driver');

            if ($driver === 'test' && $this->app->isProduction() && ! config('booking.otp.allow_test_in_production')) {
                throw new RuntimeException('OTP_DRIVER=test открывает любой аккаунт кодом 0000. Настройте SMS-шлюз (OTP_DRIVER=http) или, если это демо-стенд, задайте OTP_ALLOW_TEST_IN_PRODUCTION=true.');
            }

            return new OtpService(match ($driver) {
                'test' => null,
                'log' => new LogCodeSender,
                'http' => new HttpCodeSender((string) config('booking.otp.http.url'), (string) config('booking.otp.http.token')),
                default => throw new InvalidArgumentException("Неизвестный OTP_DRIVER: {$driver}"),
            });
        });
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->isProduction());

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceHttps();
        }

        // Точные лимиты на отправку кода — в OtpService. Здесь общая защита от перебора и спама.
        RateLimiter::for('forms', fn (Request $request) => Limit::perMinute(60)->by($request->user()->id ?? $request->ip()));
    }
}
