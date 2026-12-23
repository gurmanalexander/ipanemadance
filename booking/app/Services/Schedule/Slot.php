<?php

namespace App\Services\Schedule;

use App\Enums\BookingFormat;
use Carbon\CarbonImmutable;

final readonly class Slot
{
    public function __construct(
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public BookingFormat $format,
        public int $capacity,
    ) {}
}
