<?php

namespace App\Modules\AirTickets\Support\Types;

use App\Modules\AirTickets\Support\TicketMoney;

/**
 * TT · air_ticket (air_ticket.v1): tickets sold, or other days taken for a fee:
 *
 *   Dr money             what was paid at once
 *   Dr 1100 (customer)   the rest
 *   Cr 2010 (supplier)   what the airline or the consolidator takes
 *   Cr 4956              the difference; sold below what it cost: Dr 5990
 *
 * Added by hand (batch 27).
 */
final class AirTicketType extends TicketVoucherType
{
    public function key(): string
    {
        return 'air_ticket';
    }

    protected function customerSide(): string
    {
        return 'debit';
    }

    protected function rest(array $meta): array
    {
        $of = fn (string $key) => (int) ($meta[$key] ?? 0);

        return [[TicketMoney::PAYABLE, 'credit', $of('cost_paisa')], [TicketMoney::EARNED, 'credit', $of('earned_paisa')], [TicketMoney::LOSS, 'debit', $of('loss_paisa')]];
    }
}
