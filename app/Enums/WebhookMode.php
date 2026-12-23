<?php

namespace App\Enums;

enum WebhookMode: string
{
    case Off = 'off';
    /** Встроенная имитация внешней системы. */
    case Test = 'test';
    case Custom = 'custom';
}
