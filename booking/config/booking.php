<?php

return [

    // Страна для номеров, введённых без «+».
    'phone_region' => env('BOOKING_PHONE_REGION', 'RU'),

    // На сколько дней вперёд, считая сегодня, открыта запись.
    'horizon_days' => 30,

    // Сколько предстоящих записей один клиент может держать у одного администратора.
    'max_active_per_client' => (int) env('BOOKING_MAX_ACTIVE_PER_CLIENT', 10),

    'otp' => [
        // test — всегда 0000, ничего не отправляется;
        // log  — случайный код пишется в лог (отладка);
        // smsru — случайный код уходит через SMS.RU;
        // http — случайный код уходит в свой шлюз.
        'driver' => env('OTP_DRIVER', 'test'),

        // В продакшне тестовый код открывает любой аккаунт, поэтому нужен второй явный флаг.
        'allow_test_in_production' => (bool) env('OTP_ALLOW_TEST_IN_PRODUCTION', false),

        'ttl_minutes' => 10,
        'max_attempts' => 5,
        'max_sends_per_10_minutes' => (int) env('OTP_MAX_SENDS_PER_10_MINUTES', 10),
        'max_sends_per_day' => (int) env('OTP_MAX_SENDS_PER_DAY', 50),
        'max_sends_per_ip_10_minutes' => (int) env('OTP_MAX_SENDS_PER_IP', 60),

        'max_sends_total_per_day' => (int) env('OTP_MAX_SENDS_TOTAL_PER_DAY', 5000),

        'smsru' => [
            'api_id' => env('SMSRU_API_ID'),
            'from' => env('SMSRU_FROM'),
        ],

        'http' => [
            'url' => env('SMS_GATEWAY_URL'),
            'token' => env('SMS_GATEWAY_TOKEN'),
        ],
    ],

    // Кто отвечает за персональные данные. Показывается на странице /privacy.
    'operator' => [
        'name' => env('OPERATOR_NAME'),
        'contact' => env('OPERATOR_CONTACT'),
    ],

    // Журнал содержит имена и телефоны, поэтому хранится не дольше нужного.
    'journal_days' => 90,

    'webhooks' => [
        'timeout_seconds' => 10,
        // Паузы между попытками в минутах. Попыток на одну больше, чем пауз.
        'backoff_minutes' => [1, 5, 15, 60, 360],
        // Разрешает http:// и адреса внутренней сети. Только для локальной разработки.
        'allow_insecure_targets' => (bool) env('WEBHOOK_ALLOW_INSECURE_TARGETS', false),
        // Встроенная имитация внешней системы. sink_url — адрес приложения изнутри контейнера с очередью.
        'sink_enabled' => (bool) env('WEBHOOK_SINK_ENABLED', false),
        'sink_url' => env('WEBHOOK_SINK_URL', env('APP_URL', 'http://localhost:8000')),
    ],

];
