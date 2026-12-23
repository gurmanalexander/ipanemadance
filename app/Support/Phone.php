<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

final class Phone
{
    /** Приводит номер к E.164 или возвращает null, если такого номера не бывает. */
    public static function normalize(?string $input): ?string
    {
        if (blank($input) || mb_strlen($input) > 32) {
            return null;
        }

        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse($input, config('booking.phone_region'));
        } catch (NumberParseException) {
            return null;
        }

        return $util->isPossibleNumber($number) && $util->isValidNumber($number)
            ? $util->format($number, PhoneNumberFormat::E164)
            : null;
    }

    public static function format(string $phone): string
    {
        try {
            $util = PhoneNumberUtil::getInstance();

            return $util->format($util->parse($phone), PhoneNumberFormat::INTERNATIONAL);
        } catch (NumberParseException) {
            return $phone;
        }
    }
}
