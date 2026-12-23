<?php

namespace App\Modules\ServiceWarranty\Support;

use App\Modules\ServiceBookings\Models\ServiceBooking;

/** M81.13 The free return visit: a booking of its own, tied to the first one by parent_id, made only by Claims::accept(). Added by hand (batch 24). */
final class Visits
{
    /** Under the warranty: no price, no visit charge, no commission, no fee; it counts for no penalty, no rating and no limit of bookings. */
    public static function isFree(ServiceBooking $booking): bool
    {
        return $booking->parent_id !== null;
    }
}
