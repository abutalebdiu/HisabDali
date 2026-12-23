<?php

namespace App\Modules\AirTickets\Support;

use App\Models\Business;
use App\Modules\AirTickets\Models\AirTicket;
use App\Modules\AirTickets\Models\AirTicketEvent;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M44.04 What happens to a ticket after it was sold: a refund, whole or of a
 * part, and other days with a fee; and undoing the last of them. All sums
 * are typed; what the customer gets follows from them:
 *
 *   airline gives back + the agency gives out of its own - the agency keeps = the customer gets
 *
 * Added by hand (batch 27).
 */
final class TicketChanges
{
    /**
     * What a ticket stands at, from its own sums and what happened since: earned = what selling it earned (losses
     * left out), profit = everything together.
     *
     * @return array{price: int, cost: int, earned: int, airline: int, charge: int, own: int, customer: int, profit: int, price_left: int, cost_left: int}
     */
    public static function sums(AirTicket $ticket, ?iterable $events = null): array
    {
        $events = collect($events ?? $ticket->events)->filter(fn (AirTicketEvent $e) => $e->undone_at === null);
        $changes = $events->where('kind', AirTicketEvent::CHANGE);
        $refunds = $events->where('kind', AirTicketEvent::REFUND);
        $price = $ticket->price_paisa + (int) $changes->sum('price_paisa');
        $cost = $ticket->cost_paisa + (int) $changes->sum('cost_paisa');
        $sum = array_map(fn (string $of) => (int) $refunds->sum($of.'_paisa'), ['airline' => 'airline', 'charge' => 'charge', 'own' => 'own', 'customer' => 'customer']);

        return ['price' => $price, 'cost' => $cost, 'earned' => max(0, $ticket->price_paisa - $ticket->cost_paisa) + (int) $changes->sum(fn (AirTicketEvent $e) => max(0, $e->price_paisa - $e->cost_paisa))]
            + $sum + ['profit' => $price - $cost + $sum['charge'] - $sum['own'], 'price_left' => $price - $sum['customer'], 'cost_left' => $cost - $sum['airline']];
    }

    /**
     * The sum of a refund, line by line, before anything is written.
     *
     * @return array{airline_paisa: int, charge_paisa: int, own_paisa: int, customer_paisa: int, earned_back_paisa: int, loss_paisa: int}
     *
     * @throws TicketException nothing_back, charge_over, airline_over, customer_over
     */
    public static function reckon(AirTicket $ticket, int $airline, int $charge, int $own, ?iterable $events = null): array
    {
        $now = self::sums($ticket, $events);
        $customer = $airline + $own - $charge;

        if ($airline + $own + $charge === 0) {
            throw new TicketException('nothing_back', [], 'airline');
        }
        if ($customer < 0) {
            throw new TicketException('charge_over', [], 'charge');
        }
        if ($airline > $now['cost_left']) {
            throw new TicketException('airline_over', [], 'airline');
        }
        if ($customer > $now['price_left']) {
            throw new TicketException('customer_over', [], 'own');
        }

        // First what was earned on the ticket goes, only then it is a loss.
        $back = min($now['own'] + $own, $now['earned']) - min($now['own'], $now['earned']);

        return ['airline_paisa' => $airline, 'charge_paisa' => $charge, 'own_paisa' => $own, 'customer_paisa' => $customer, 'earned_back_paisa' => $back, 'loss_paisa' => $own - $back];
    }

    /**
     * @param  array<string, mixed>  $data  airline, charge, own, money (paisa, what is handed over now), account_id, part, reason, form_key
     *
     * @throws TicketException|\Throwable
     */
    public static function refund(AirTicket $ticket, array $data, string $userId): AirTicketEvent
    {
        return self::write($ticket, $data, function (Business $business, AirTicketSale $sale, AirTicket $row) use ($data, $userId) {
            $sums = self::reckon($row, $data['airline'], $data['charge'], $data['own'], Tickets::events([$row->getKey()]));

            if ($data['money'] > $sums['customer_paisa']) {
                throw new TicketException('money_over', [], 'money');
            }
            if ($sale->party_id === null && $data['money'] !== $sums['customer_paisa']) {
                throw new TicketException('walk_in_back', [], 'money');
            }

            $voucher = TicketMoney::refunded($business, $sale, $sums, $data['money'], $data['account_id'] ?? null, self::note($row, $data), $userId);
            $part = ! empty($data['part']);
            $event = self::event($row, AirTicketEvent::REFUND, ['voucher_id' => $voucher->getKey(), 'part' => $part, 'was' => ['state' => $row->state], 'became' => ['state' => $part ? AirTicket::PART : AirTicket::REFUNDED]]
                + array_intersect_key($sums, array_flip(['airline_paisa', 'charge_paisa', 'own_paisa', 'customer_paisa'])), $data, $userId);
            $row->forceFill(['state' => $event->became['state']])->save();

            return $event;
        });
    }

    /**
     * Other days, a new ticket number, and the fee for it.
     *
     * @param  array<string, mixed>  $data  departs_on, returns_on, ticket_number, cost, price (paisa), below_ok, reason, form_key, and the money as TicketMoney::sold()
     * @return array{event: AirTicketEvent, change_paisa: int}
     *
     * @throws TicketException|\Throwable
     */
    public static function change(AirTicket $ticket, array $data, string $userId): array
    {
        $change = 0;
        $event = self::write($ticket, $data, function (Business $business, AirTicketSale $sale, AirTicket $row) use ($data, $userId, &$change) {
            $was = self::facts($row);
            $now = ['departs_on' => $data['departs_on'] ?? null, 'returns_on' => $data['returns_on'] ?? null, 'ticket_number' => $data['ticket_number'] ?? null ?: $row->ticket_number];

            if ($row->state === AirTicket::REFUNDED) {
                throw new TicketException('refunded_already');
            }
            if ($was === $now && $data['cost'] + $data['price'] === 0) {
                throw new TicketException('nothing_changed', [], 'departs_on');
            }
            if ($now['ticket_number'] !== $was['ticket_number'] && Tickets::numberTaken((string) $row->business_id, $now['ticket_number'], (string) $row->getKey())) {
                throw new TicketException('number_taken', ['number' => $now['ticket_number']], 'ticket_number');
            }
            if ($data['price'] < $data['cost'] && empty($data['below_ok'])) {
                throw new TicketException('below_cost', [], 'below_ok');
            }

            $voucher = null;

            if ($data['cost'] + $data['price'] > 0) {
                [$voucher, $change] = TicketMoney::sold($business, $sale, [[$data['price'], $data['cost']]], ['day' => TicketMoney::today(), 'ref' => $sale->voucher_id, 'notes' => self::note($row, $data)] + $data, $userId);
            }

            $event = self::event($row, AirTicketEvent::CHANGE, ['voucher_id' => $voucher?->getKey(), 'cost_paisa' => $data['cost'], 'price_paisa' => $data['price'], 'was' => $was, 'became' => $now], $data, $userId);
            $row->forceFill($now + ($data['cost'] > 0 ? ['matched_at' => null, 'matched_by' => null] : []))->save();

            return $event;
        });

        return ['event' => $event, 'change_paisa' => $change];
    }

    /**
     * The last refund or change was a mistake.
     *
     * @throws TicketException|\Throwable
     */
    public static function undo(AirTicketEvent $event, string $reason, string $userId): void
    {
        DB::transaction(function () use ($event, $reason, $userId) {
            Tickets::lock($event->ticket->sale_id);
            $row = AirTicketEvent::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($event->getKey());

            if ($row->undone_at !== null || $row->kind === AirTicketEvent::VOIDED) {
                throw new TicketException('undone_already');
            }
            if ($row->voucher !== null) {
                // TicketKeeper puts the ticket right.
                Vouchers::reverse($row->voucher, $reason, $userId);

                return;
            }

            self::mayUndo($row);
            self::putBack($row);
        });
    }

    /** Only the last thing that stands on a ticket can be taken back. @throws TicketException later_first, number_taken */
    public static function mayUndo(AirTicketEvent $event): void
    {
        $last = Tickets::events([$event->ticket_id])->last();
        $number = $event->was['ticket_number'] ?? null;

        if ((string) $last?->getKey() !== (string) $event->getKey()) {
            throw new TicketException('later_first');
        }
        if ($number !== null && Tickets::numberTaken((string) $event->business_id, $number, (string) $event->ticket_id)) {
            throw new TicketException('number_taken', ['number' => $number]);
        }
    }

    /** The ticket as it was before. */
    public static function putBack(AirTicketEvent $event): void
    {
        $ticket = AirTicket::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($event->ticket_id);
        $event->forceFill(['undone_at' => now()])->save();
        $ticket->forceFill(array_intersect_key((array) $event->was, array_flip(['state', 'departs_on', 'returns_on', 'ticket_number'])))->save();
        Audit::record('service.travel.ticket.undone', $ticket, summary: __('air_tickets.audit.undone', ['name' => $ticket->auditLabel(), 'what' => __('air_tickets.events.'.$event->kind, [], 'bn')], 'bn'), meta: ['event_id' => (string) $event->getKey()], business: Business::query()->findOrFail($ticket->business_id));
    }

    /** @param \Closure(Business, AirTicketSale, AirTicket): AirTicketEvent $do */
    private static function write(AirTicket $ticket, array $data, \Closure $do): AirTicketEvent
    {
        return DB::transaction(function () use ($ticket, $data, $do) {
            $sale = Tickets::lock($ticket->sale_id);
            $key = strtolower((string) $data['form_key']);

            if (($have = AirTicketEvent::query()->withoutGlobalScope('business')->where('business_id', $sale->business_id)->where('form_key', $key)->first()) !== null) {
                return $have;
            }

            $row = $sale->tickets()->whereKey($ticket->getKey())->firstOrFail();

            if ($row->isVoid()) {
                throw new TicketException('not_standing');
            }

            return $do(Business::query()->findOrFail($sale->business_id), $sale, $row);
        });
    }

    private static function event(AirTicket $ticket, string $kind, array $values, array $data, string $userId): AirTicketEvent
    {
        $event = new AirTicketEvent;
        $event->forceFill(['business_id' => $ticket->business_id, 'ticket_id' => $ticket->getKey(), 'kind' => $kind, 'day' => TicketMoney::today(), 'reason' => $data['reason'] ?? null, 'form_key' => strtolower((string) $data['form_key']), 'created_by' => $userId] + $values)->save();
        Audit::record('service.travel.ticket.'.$kind, $ticket, summary: __('air_tickets.audit.'.$kind, ['name' => $ticket->auditLabel()], 'bn'), meta: ['event_id' => (string) $event->getKey(), 'was' => $event->was, 'became' => $event->became], business: Business::query()->findOrFail($ticket->business_id));

        return $event;
    }

    /** @return array{departs_on: ?string, returns_on: ?string, ticket_number: ?string} */
    private static function facts(AirTicket $ticket): array
    {
        return ['departs_on' => $ticket->departs_on?->toDateString(), 'returns_on' => $ticket->returns_on?->toDateString(), 'ticket_number' => $ticket->ticket_number];
    }

    private static function note(AirTicket $ticket, array $data): string
    {
        return mb_substr($ticket->auditLabel().(filled($data['reason'] ?? null) ? ': '.$data['reason'] : ''), 0, 200);
    }
}
