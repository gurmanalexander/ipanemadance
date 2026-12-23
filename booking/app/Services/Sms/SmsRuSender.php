<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Сервис SMS.RU. Об ошибке он сообщает в теле ответа, а HTTP-статус остаётся 200,
 * поэтому проверяем и общий результат, и результат по номеру.
 */
final readonly class SmsRuSender implements SmsSender
{
    private const string URL = 'https://sms.ru/sms/send';

    public function __construct(private string $apiId, private ?string $from = null) {}

    public function send(string $phone, string $text): void
    {
        $response = Http::asForm()->timeout(10)->post(self::URL, array_filter([
            'api_id' => $this->apiId,
            'to' => ltrim($phone, '+'),
            'msg' => $text,
            'from' => $this->from,
            'json' => 1,
        ]))->throw();

        $message = collect((array) $response->json('sms'))->first();
        $result = is_array($message) ? $message : (array) $response->json();

        if ($response->json('status') !== 'OK' || ($result['status'] ?? null) !== 'OK') {
            throw new RuntimeException(sprintf('SMS.RU: %s %s', $result['status_code'] ?? '—', $result['status_text'] ?? 'непонятный ответ'));
        }
    }
}
