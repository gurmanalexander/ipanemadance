<?php

namespace App\Enums;

enum WebhookEvent: string
{
    case BookingCreated = 'booking.created';
    case BookingCancelled = 'booking.cancelled';
}
