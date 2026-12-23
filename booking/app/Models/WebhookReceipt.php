<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * То, что получила встроенная тестовая «внешняя система».
 *
 * @property string $event_id
 */
class WebhookReceipt extends Model
{
    use MassPrunable;

    public $timestamps = false;

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('received_at', '<', now()->subDays((int) config('booking.journal_days')));
    }
}
