<?php

namespace App\Services\Otp;

use App\Models\OtpCode;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TestSmsSender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class OtpService
{
    public const string TEST_CODE = '0000';

    public function __construct(private SmsSender $sms) {}

    public function isTestMode(): bool
    {
        return $this->sms instanceof TestSmsSender;
    }

    public function codeLength(): int
    {
        return $this->isTestMode() ? strlen(self::TEST_CODE) : 6;
    }

    /** @throws ValidationException */
    public function send(string $phone, ?string $ip): void
    {
        $this->throttle($phone, (string) $ip);

        $code = $this->isTestMode() ? self::TEST_CODE : str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        // Одна строка на номер: новый код отменяет предыдущий.
        OtpCode::query()->upsert([[
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes((int) config('booking.otp.ttl_minutes')),
            'created_at' => now(),
        ]], ['phone'], ['code_hash', 'attempts', 'expires_at', 'created_at']);

        try {
            $this->sms->send($phone, "Код для входа: {$code}. Никому его не сообщайте.");
        } catch (Throwable $e) {
            Log::error('Не удалось отправить код', ['error' => $e->getMessage()]);

            throw ValidationException::withMessages(['phone' => 'Не получилось отправить код. Попробуйте ещё раз через минуту.']);
        }
    }

    /** @throws ValidationException */
    public function verify(string $phone, string $code): void
    {
        // Исключение бросаем после транзакции, иначе откат сотрёт счётчик попыток.
        $error = DB::transaction(function () use ($phone, $code): ?string {
            $otp = OtpCode::query()->where('phone', $phone)->lockForUpdate()->first();

            if ($otp === null || $otp->expires_at->isPast() || $otp->attempts >= (int) config('booking.otp.max_attempts')) {
                return 'Код больше не действует. Запросите новый.';
            }

            if (! Hash::check($code, $otp->code_hash)) {
                $otp->increment('attempts');

                return 'Неверный код. Проверьте и введите ещё раз.';
            }

            $otp->delete();

            return null;
        });

        if ($error !== null) {
            throw ValidationException::withMessages(['code' => $error]);
        }
    }

    private function throttle(string $phone, string $ip): void
    {
        $limits = [
            ["otp:phone:{$phone}", (int) config('booking.otp.max_sends_per_10_minutes'), 600],
            ["otp:day:{$phone}", (int) config('booking.otp.max_sends_per_day'), 86_400],
            ["otp:ip:{$ip}", (int) config('booking.otp.max_sends_per_ip_10_minutes'), 600],
        ];

        // Сначала увеличиваем счётчик, потом сравниваем: иначе параллельные запросы прошли бы проверку все сразу.
        foreach ($limits as [$key, $max, $seconds]) {
            if ($this->hit($key, $seconds) > $max) {
                $minutes = max(1, (int) ceil(((int) Cache::get("{$key}:until") - now()->getTimestamp()) / 60));

                throw ValidationException::withMessages(['phone' => "Слишком много запросов кода. Попробуйте через {$minutes} мин."]);
            }
        }

        // Общий потолок бережёт деньги на счёте, если коды начнут запрашивать тысячами с разных адресов.
        if ($this->hit('otp:total', 86_400) > (int) config('booking.otp.max_sends_total_per_day')) {
            Log::critical('Исчерпан дневной лимит SMS: вход и запись новых клиентов остановлены');

            throw ValidationException::withMessages(['phone' => 'Сейчас не получается отправить код. Попробуйте позже.']);
        }
    }

    /**
     * Не RateLimiter::hit(): при одновременных запросах он может принять чужую первую попытку за новое окно
     * и записать единицу поверх набежавшего счётчика. Тогда уходит больше SMS, чем разрешено.
     */
    private function hit(string $key, int $seconds): int
    {
        Cache::add("{$key}:until", now()->addSeconds($seconds)->getTimestamp(), $seconds);
        Cache::add($key, 0, $seconds);

        return (int) Cache::increment($key);
    }
}
