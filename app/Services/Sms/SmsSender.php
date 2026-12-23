<?php

namespace App\Services\Sms;

/** Если сообщение не ушло, отправитель бросает исключение. */
interface SmsSender
{
    public function send(string $phone, string $text): void;
}
