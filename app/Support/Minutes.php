<?php

namespace App\Support;

/** Время суток хранится минутами от полуночи: так «24:00» остаётся концом дня, а не его началом. */
final class Minutes
{
    public static function fromTime(string $time): int
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $time));

        return $hours * 60 + $minutes;
    }

    public static function toTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
