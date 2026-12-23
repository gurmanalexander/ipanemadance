<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use IntlDateFormatter;
use IntlTimeZone;

final class Timezones
{
    /** Например, «Москва, UTC+3». */
    public static function label(string $timezone): string
    {
        if ($timezone === 'UTC') {
            return 'UTC';
        }

        // PHP и ICU обновляют списки поясов независимо: свежего пояса в ICU может ещё не быть.
        $city = IntlTimeZone::createTimeZone($timezone)?->getID() === $timezone
            ? (new IntlDateFormatter('ru', timezone: $timezone, pattern: 'VVV'))->format(0)
            : str_replace('_', ' ', Str::afterLast($timezone, '/'));
        $offset = CarbonImmutable::now($timezone)->format('P');
        $offset = preg_replace(['/^([+-])0/', '/:00$/'], ['$1', ''], $offset);

        return "{$city}, UTC{$offset}";
    }

    /** @return array<int, array{value: string, label: string}> */
    public static function options(): array
    {
        return collect(timezone_identifiers_list())
            ->map(fn (string $timezone) => [
                'value' => $timezone,
                'label' => self::label($timezone),
                'offset' => CarbonImmutable::now($timezone)->utcOffset(),
            ])
            ->sortBy([['offset', 'asc'], ['label', 'asc']])
            ->map(fn (array $option) => ['value' => $option['value'], 'label' => $option['label']])
            ->values()
            ->all();
    }
}
