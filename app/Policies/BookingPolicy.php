<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

final class BookingPolicy
{
    public function cancelAsClient(User $user, Booking $booking): bool
    {
        return $booking->client_id === $user->id;
    }

    public function cancelAsAdministrator(User $user, Booking $booking): bool
    {
        return $booking->calendar_id === $user->calendar?->id;
    }
}
