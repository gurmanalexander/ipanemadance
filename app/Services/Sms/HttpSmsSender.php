<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;

/** Свой шлюз: POST {phone, text} с Bearer-токеном. */
final readonly class HttpSmsSender implements SmsSender
{
    public function __construct(private string $url, private string $token) {}

    public function send(string $phone, string $text): void
    {
        Http::withToken($this->token)
            ->timeout(10)
            ->post($this->url, ['phone' => $phone, 'text' => $text])
            ->throw();
    }
}
