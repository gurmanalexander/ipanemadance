<?php

namespace App\Services\Otp;

use Illuminate\Support\Facades\Http;

/**
 * Отправка через HTTP-шлюз: POST {phone, text} с Bearer-токеном.
 * Формат конкретного провайдера меняется только здесь.
 */
final readonly class HttpCodeSender implements CodeSender
{
    public function __construct(private string $url, private string $token) {}

    public function send(string $phone, string $code): void
    {
        Http::withToken($this->token)
            ->timeout(10)
            ->post($this->url, ['phone' => $phone, 'text' => "Код для входа: {$code}. Никому его не сообщайте."])
            ->throw();
    }
}
