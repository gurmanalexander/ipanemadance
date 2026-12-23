<?php

namespace App\Jobs;

use App\Services\Health;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Отметка о том, что очередь обрабатывается. По ней мониторинг замечает остановку. */
final class QueueHeartbeat implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function handle(Health $health): void
    {
        $health->beat('queue');
    }
}
