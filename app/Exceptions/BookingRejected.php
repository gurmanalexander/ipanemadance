<?php

namespace App\Exceptions;

use RuntimeException;

/** Ожидаемый отказ, текст которого показывается пользователю. */
final class BookingRejected extends RuntimeException
{
    public static function unavailable(): self
    {
        return new self('Это время больше недоступно для записи. Выберите другое.');
    }

    public static function full(): self
    {
        return new self('Это время только что заняли. Выберите другое.');
    }

    public static function duplicate(): self
    {
        return new self('Вы уже записаны на это время.');
    }

    public static function limit(int $limit): self
    {
        return new self("В этом календаре можно иметь не больше {$limit} предстоящих записей. Отмените одну в разделе «Мои записи», чтобы записаться снова.");
    }

    public static function alreadyStarted(): self
    {
        return new self('Запись уже началась или прошла, отменить её нельзя.');
    }

    public static function calendarHasBookings(): self
    {
        return new self('К вам ещё записаны клиенты. Отмените предстоящие записи, чтобы люди об этом узнали, и повторите.');
    }
}
