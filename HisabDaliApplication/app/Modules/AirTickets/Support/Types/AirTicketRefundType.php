<?php

namespace App\Modules\AirTickets\Support\Types;

use App\Modules\AirTickets\Support\TicketMoney;

/**
 * TU · air_ticket_refund (air_ticket_refund.v1): a ticket or a part of it given back:
 *
 *   Dr 2010 (supplier)   what the airline gives back
 *   Dr 4956, Dr 5990     what the agency gives out of its own: first what it earned on the ticket, then a loss
 *   Cr 4959              what the agency keeps as its charge
 *   Cr money             what the customer gets at once
 *   Cr 1100 (customer)   the rest of what he gets
 *
 * Added by hand (batch 27).
 */
final class AirTicketRefundType extends TicketVoucherType
{
    public function key(): string
    {
        return 'air_ticket_refund';
    }

    protected function customerSide(): string
    {
        return 'credit';
    }

    protected function rest(array $meta): array
    {
        $of = fn (string $key) => (int) ($meta[$key] ?? 0);

        return [[TicketMoney::PAYABLE, 'debit', $of('airline_paisa')], [TicketMoney::EARNED, 'debit', $of('earned_back_paisa')], [TicketMoney::LOSS, 'debit', $of('loss_paisa')], [TicketMoney::CHARGE, 'credit', $of('charge_paisa')]];
    }
}
