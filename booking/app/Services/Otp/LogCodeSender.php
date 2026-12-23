<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Log;

final class LogCodeSender implements CodeSender
{
    public function send(string $phone, string $code): void
    {
        Log::info('Код подтверждения', ['phone' => $phone, 'code' => $code]);
    }
}
