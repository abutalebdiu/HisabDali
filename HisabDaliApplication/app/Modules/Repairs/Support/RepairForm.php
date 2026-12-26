<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\Serials\Support\Serials;
use App\Modules\Warranties\Support\Warranties;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Support\Facades\Route;

/** M63.03 What the page of a ticket says beside the ticket itself: what the shop knows about the number, and the text to send. Reads only. Added by hand (batch 38). */
final class RepairForm
{
    /**
     * Was the thing sold here, and does a warranty run today: by its IMEI or serial.
     *
     * @return array{sold: bool, until: ?string, by: ?string, claim: ?string, look: ?string}|null null = no number, or the shop does not know it
     */
    public static function known(Business $business, RepairTicket $ticket): ?array
    {
        $number = (string) $ticket->imei;

        if (strlen($number) < 5 || ! class_exists(Serials::class) || ! class_exists(Warranties::class) || ($unit = Serials::find($business, $number)) === null) {
            return null;
        }

        $warranty = Warranties::now($business, $number);

        return [
            'sold' => $unit->state === 'sold', 'until' => $warranty === null ? null : Display::date($warranty->ends_on), 'by' => $warranty?->given_by,
            'claim' => $warranty !== null && Route::has('panel.warranty_claims.create') && Access::allows('commerce.phone_shop.warranty.manage') ? route('panel.warranty_claims.create', ['warranty' => $warranty->getKey()]) : null,
            'look' => Route::has('panel.serials.index') && Access::allows('core.inventory.item.view') ? route('panel.serials.index', ['q' => $number]) : null,
        ];
    }

    /** What a ticket says in words, to send from the own phone: no IMEI, no mobile. */
    public static function words(Business $business, RepairTicket $ticket, array $money): string
    {
        $t = fn (string $key, array $v = []) => (string) __('repairs.words.'.$key, $v);

        return implode("\n", array_filter([
            $business->name, $t('ticket', ['n' => $ticket->number(), 'thing' => $ticket->thing()]),
            $t('state', ['state' => __('repairs.states.'.($ticket->failed() && $ticket->state !== RepairTicket::CANCELLED ? 'failed_'.$ticket->state : $ticket->state))]),
            $money['billed'] || $ticket->price_paisa > 0 && $money['total'] > 0 ? $t($money['billed'] ? 'total' : 'price', ['sum' => Money::show($money['total'])]) : null,
            $money['paid'] > 0 ? $t('paid', ['sum' => Money::show($money['paid'])]) : null, $money['due'] > 0 ? $t('due', ['sum' => Money::show($money['due'])]) : null,
            $ticket->due_on && in_array($ticket->state, [RepairTicket::PLANNED, RepairTicket::ACTIVE], true) ? $t('day', ['day' => Display::date($ticket->due_on)]) : null,
        ]));
    }
}
