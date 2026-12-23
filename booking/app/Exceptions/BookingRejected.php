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
        return new self('Последнее место только что заняли. Выберите другое время.');
    }

    public static function duplicate(): self
    {
        return new self('Вы уже записаны на это время.');
    }

    public static function limit(int $limit): self
    {
        return new self("Можно держать не больше {$limit} предстоящих записей. Отмените одну из них, чтобы записаться снова.");
    }

    public static function alreadyStarted(): self
    {
        return new self('Запись уже началась или прошла, отменить её нельзя.');
    }
}
