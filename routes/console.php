<?php

use App\Enums\DeliveryStatus;
use App\Jobs\DeliverWebhook;
use App\Jobs\QueueHeartbeat;
use App\Models\OtpCode;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookReceipt;
use App\Services\Health;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;

Artisan::command('webhooks:retry', function () {
    // Очередь стоит: новые задания только раздули бы её. Событие не потеряется, оно хранится в журнале.
    if (Queue::size() >= 1000) {
        $this->warn('Очередь не успевает обрабатываться, повторы отложены.');

        return;
    }

    $ids = WebhookDelivery::query()
        ->where('status', DeliveryStatus::Pending)
        ->where('next_attempt_at', '<=', now())
        ->oldest('next_attempt_at')
        ->limit(500)
        ->pluck('id');

    $ids->each(fn (string $id) => DeliverWebhook::dispatch($id));

    $this->info("Поставлено в очередь: {$ids->count()}");
})->purpose('Отправить webhook, для которых подошло время повтора');

Artisan::command('demo:seed', function () {
    if (User::query()->exists()) {
        $this->info('В базе уже есть данные, демо-данные не добавлены.');

        return;
    }

    $this->call('db:seed', ['--force' => true]);
})->purpose('Добавить демо-данные в пустую базу');

Schedule::command('webhooks:retry')->everyMinute()->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [OtpCode::class, WebhookDelivery::class, WebhookReceipt::class]])->daily();
Schedule::command('queue:prune-failed', ['--hours' => 720])->daily();

Schedule::call(function (Health $health) {
    $health->beat('scheduler');
    QueueHeartbeat::dispatch();
})->everyMinute()->name('heartbeat');
