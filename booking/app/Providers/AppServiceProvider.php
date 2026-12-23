<?php

namespace App\Providers;

use App\Services\Sms\HttpSmsSender;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsRuSender;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TestSmsSender;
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
        $this->app->singleton(SmsSender::class, function () {
            $driver = config('booking.otp.driver');

            if ($driver === 'test' && $this->app->isProduction() && ! config('booking.otp.allow_test_in_production')) {
                throw new RuntimeException('OTP_DRIVER=test открывает любой аккаунт кодом 0000. Настройте отправку SMS (OTP_DRIVER=smsru или http) или, если это демо-стенд, задайте OTP_ALLOW_TEST_IN_PRODUCTION=true.');
            }

            return match ($driver) {
                'test' => new TestSmsSender,
                'log' => new LogSmsSender,
                'smsru' => new SmsRuSender((string) config('booking.otp.smsru.api_id'), config('booking.otp.smsru.from')),
                'http' => new HttpSmsSender((string) config('booking.otp.http.url'), (string) config('booking.otp.http.token')),
                default => throw new InvalidArgumentException("Неизвестный OTP_DRIVER: {$driver}"),
            };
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
