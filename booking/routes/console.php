<?php

use App\Enums\DeliveryStatus;
use App\Jobs\DeliverWebhook;
use App\Models\OtpCode;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('webhooks:retry', function () {
    $ids = WebhookDelivery::query()
        ->where('status', DeliveryStatus::Pending)
        ->where('next_attempt_at', '<=', now())
        ->oldest('next_attempt_at')
        ->limit(500)
        ->pluck('id');

    $ids->each(fn (string $id) => DeliverWebhook::dispatch($id));

    $this->info("Поставлено в очередь: {$ids->count()}");
})->purpose('Отправить webhook, для которых подошло время повтора');

Schedule::command('webhooks:retry')->everyMinute()->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [OtpCode::class]])->daily();
