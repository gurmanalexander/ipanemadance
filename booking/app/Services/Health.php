<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Состояние фоновых процессов. Сайт может открываться и без очереди с планировщиком,
 * но тогда молча перестают уходить вебхуки и SMS.
 */
final class Health
{
    private const int SILENCE_MINUTES = 5;

    public function beat(string $process): void
    {
        Cache::put("heartbeat:{$process}", now()->getTimestamp(), now()->addDay());
    }

    /** @return array<string, bool> */
    public function checks(): array
    {
        try {
            DB::select('select 1');

            return [
                'database' => true,
                'scheduler' => $this->isAlive('scheduler'),
                'queue' => $this->isAlive('queue'),
                // Событие, которое давно пора отправить, а попытки всё нет.
                'webhooks' => WebhookDelivery::query()
                    ->where('status', DeliveryStatus::Pending)
                    ->where('next_attempt_at', '<', now()->subMinutes(15))
                    ->doesntExist(),
            ];
        } catch (Throwable $e) {
            Log::critical('База данных недоступна', ['error' => $e->getMessage()]);

            return ['database' => false];
        }
    }

    private function isAlive(string $process): bool
    {
        return (int) Cache::get("heartbeat:{$process}", 0) >= now()->subMinutes(self::SILENCE_MINUTES)->getTimestamp();
    }
}
