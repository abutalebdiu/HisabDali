<?php

namespace App\Modules\TravelBookings\Support\Types;

use App\Modules\TravelBookings\Support\Payments;

/** TK · travel_refund (travel_refund.v1, M44.03): money held for a booking goes back, and what the agency keeps by agreement: Dr 2160 / Cr money, Cr 4959. [To confirm with the accountant, G4.] Added by hand (batch 27). */
final class TravelRefundType extends TravelType
{
    public function key(): string
    {
        return 'travel_refund';
    }

    protected function accounts(): array
    {
        return [Payments::HELD => 'debit', Payments::KEPT => 'credit'];
    }

    protected function moneySide(): ?string
    {
        return 'credit';
    }
}
