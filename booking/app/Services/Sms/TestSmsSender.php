<?php

namespace App\Services\Sms;

/** Тестовый режим: код всегда один и тот же, сообщения никуда не уходят. */
final class TestSmsSender implements SmsSender
{
    public function send(string $phone, string $text): void {}
}
