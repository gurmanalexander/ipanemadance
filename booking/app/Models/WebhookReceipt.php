<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * То, что получила встроенная тестовая «внешняя система».
 *
 * @property string $event_id
 */
class WebhookReceipt extends Model
{
    public $timestamps = false;
}
