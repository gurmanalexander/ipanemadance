<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $calendar_id
 * @property string $date Y-m-d. Строка, а не Carbon: у календарной даты нет часового пояса.
 */
#[Fillable(['date'])]
class ClosedDate extends Model
{
    public $timestamps = false;
}
