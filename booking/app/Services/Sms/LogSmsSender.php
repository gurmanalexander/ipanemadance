<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

final class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $text): void
    {
        Log::info('SMS', ['phone' => $phone, 'text' => $text]);
    }
}
