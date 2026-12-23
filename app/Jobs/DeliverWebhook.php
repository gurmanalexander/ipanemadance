<?php

namespace App\Jobs;

use App\Services\Webhooks\WebhookSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    /** Повторами управляет журнал доставок, а не очередь: так их видно администратору. */
    public int $tries = 1;

    public function __construct(public readonly string $deliveryId) {}

    public function handle(WebhookSender $sender): void
    {
        $sender->attempt($this->deliveryId);
    }
}
