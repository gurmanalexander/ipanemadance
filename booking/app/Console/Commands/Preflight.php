<?php

namespace App\Console\Commands;

use App\Services\Health;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Throwable;

/** Проверка настроек перед запуском. Код выхода 1 останавливает выкладку. */
final class Preflight extends Command
{
    /** Ключ из compose.yaml. Он лежит в открытом репозитории. */
    private const string DEMO_KEY = 'base64:ZGVtby1rZXktZm9yLWxvY2FsLXVzZS1vbmx5LTEyMzQ=';

    protected $signature = 'app:preflight {--processes : Проверить ещё очередь и планировщик, когда они уже запущены}';

    protected $description = 'Проверить, что настройки годятся для настоящих клиентов';

    public function handle(Health $health, Migrator $migrator): int
    {
        $driver = config('booking.otp.driver');

        $checks = [
            'APP_ENV=production, APP_DEBUG=false' => app()->isProduction() && ! config('app.debug'),
            'APP_KEY свой, не из демо-стенда' => filled(config('app.key')) && config('app.key') !== self::DEMO_KEY,
            'APP_URL начинается с https://' => str_starts_with((string) config('app.url'), 'https://'),
            'SESSION_SECURE_COOKIE=true' => config('session.secure') === true,
            'OTP_DRIVER отправляет настоящие SMS' => match ($driver) {
                'smsru' => filled(config('booking.otp.smsru.api_id')),
                'http' => filled(config('booking.otp.http.url')) && filled(config('booking.otp.http.token')),
                default => false,
            },
            'WEBHOOK_SINK_ENABLED=false' => ! config('booking.webhooks.sink_enabled'),
            'WEBHOOK_ALLOW_INSECURE_TARGETS=false' => ! config('booking.webhooks.allow_insecure_targets'),
            'OPERATOR_NAME и OPERATOR_CONTACT заполнены' => filled(config('booking.operator.name')) && filled(config('booking.operator.contact')),
            'База доступна, миграции применены' => $this->isMigrated($migrator),
        ];

        if ($this->option('processes')) {
            $state = $health->checks();
            $checks['Планировщик работает'] = $state['scheduler'] ?? false;
            $checks['Очередь работает'] = $state['queue'] ?? false;
        }

        foreach ($checks as $name => $ok) {
            $this->line(($ok ? '<info>да </info>' : '<error>нет</error>')." {$name}");
        }

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }

    private function isMigrated(Migrator $migrator): bool
    {
        try {
            $files = array_keys($migrator->getMigrationFiles(database_path('migrations')));

            return array_diff($files, $migrator->getRepository()->getRan()) === [];
        } catch (Throwable) {
            return false;
        }
    }
}
