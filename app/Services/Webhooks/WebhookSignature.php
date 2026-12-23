<?php

namespace App\Services\Webhooks;

final class WebhookSignature
{
    /** Метка времени входит в подпись, поэтому старый запрос нельзя отправить повторно с новой меткой. */
    public static function make(string $body, int $timestamp, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    public static function isValid(string $signature, string $body, int $timestamp, string $secret, int $toleranceSeconds = 300): bool
    {
        return abs(time() - $timestamp) <= $toleranceSeconds
            && hash_equals(self::make($body, $timestamp, $secret), $signature);
    }
}
