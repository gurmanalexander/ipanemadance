<?php

namespace App\Models;

use App\Enums\BookingFormat;
use App\Support\Minutes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $calendar_id
 * @property int $weekday
 * @property int $starts_at
 * @property int $ends_at
 * @property BookingFormat $format
 * @property int $capacity
 */
#[Fillable(['weekday', 'starts_at', 'ends_at', 'format', 'capacity'])]
class ScheduleInterval extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['format' => BookingFormat::class];
    }

    /** @return array{weekday: int, starts_at: string, ends_at: string, format: string, capacity: int} */
    public function toForm(): array
    {
        return [
            'weekday' => $this->weekday,
            'starts_at' => Minutes::toTime($this->starts_at),
            'ends_at' => Minutes::toTime($this->ends_at),
            'format' => $this->format->value,
            'capacity' => $this->capacity,
        ];
    }
}
