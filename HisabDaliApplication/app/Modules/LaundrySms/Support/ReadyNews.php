<?php

namespace App\Modules\LaundrySms\Support;

use App\Modules\LaundryOrders\Models\LaundryOrder;

/**
 * M43.06 Called by the work (M43.03) after the commit when an order is ready.
 * Nothing goes out here: who has to be told is read from the orders (Waiting)
 * by the page and by the job of every few minutes, so an order that is set
 * back before the SMS went is simply not in the list, one that is ready at
 * night is told in the morning, and nobody waits for a gateway at the
 * counter. Added by hand (batch 27).
 */
final class ReadyNews
{
    /** Never throws: a message is no reason to stop the work. */
    public static function ready(LaundryOrder $order): void {}
}
