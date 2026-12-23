<?php

namespace App\Modules\AirTickets\Support;

use App\Models\Voucher;
use App\Modules\AirTickets\Models\AirTicketEvent;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M44.04 A voucher of air tickets that is reversed, from whatever page: the
 * tickets of a sale are void then, a refund or a change is undone, the last
 * one first. Added by hand (batch 27).
 */
final class TicketKeeper implements VoucherKeeper
{
    private const TYPES = ['air_ticket', 'air_ticket_refund'];

    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, self::TYPES, true)) {
            return;
        }

        if (($sale = self::sale($voucher)) !== null) {
            Tickets::lock((string) $sale->getKey());

            if (Tickets::events($sale->tickets()->standing()->pluck('id')->all())->isNotEmpty()) {
                self::refuse(new TicketException('events_first'));
            }
        } elseif (($event = self::event($voucher)) !== null) {
            Tickets::lock((string) $event->ticket->sale_id);

            try {
                TicketChanges::mayUndo($event);
            } catch (TicketException $e) {
                self::refuse($e);
            }
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, self::TYPES, true)) {
            return;
        }

        if (($sale = self::sale($voucher)) !== null) {
            foreach ($sale->tickets()->standing()->get() as $ticket) {
                Tickets::markVoid($ticket, $voucher->reversal_reason, $voucher->reversed_by);
            }
        } elseif (($event = self::event($voucher)) !== null) {
            TicketChanges::putBack($event);
        }
    }

    private static function sale(Voucher $voucher): ?AirTicketSale
    {
        return $voucher->voucher_type === 'air_ticket' ? AirTicketSale::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }

    private static function event(Voucher $voucher): ?AirTicketEvent
    {
        return AirTicketEvent::query()->withoutGlobalScope('business')->standing()->where('voucher_id', $voucher->getKey())->first();
    }

    private static function refuse(TicketException $e): never
    {
        throw new VoucherException('ticket_'.$e->reason, $e->userMessage(), ['field' => 'reason']);
    }
}
