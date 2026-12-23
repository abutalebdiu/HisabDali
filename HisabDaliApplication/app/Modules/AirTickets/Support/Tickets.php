<?php

namespace App\Modules\AirTickets\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\AirTickets\Models\Airline;
use App\Modules\AirTickets\Models\AirTicket;
use App\Modules\AirTickets\Models\AirTicketEvent;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Travellers\Models\Traveller;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M44.04 Air tickets sold and taken back as if never sold: the only writer
 * of air_ticket_sales and, with TicketChanges, of air_tickets. Prices are
 * typed by people; there is no line to an airline or a GDS. What is locked
 * first is always the sale. Added by hand (batch 27).
 */
final class Tickets
{
    /**
     * Tickets for one customer in one go: one voucher for all of them.
     *
     * @param  array<string, mixed>  $data  form_key, supplier_id, airline_id, group_id, kind, from_place, to_place, via, pnr, issued_on, departs_on, returns_on, note, below_ok,
     *                                      tickets: list<{traveller_id, name, ticket_number, price_paisa, cost_paisa, fare_paisa, tax_paisa, commission_paisa}>, and the money as TicketMoney::sold()
     * @param  Party|null  $party  nobody: paid at once
     * @return array{sale: AirTicketSale, change_paisa: int}
     *
     * @throws TicketException|\Throwable
     */
    public static function sell(Business $business, ?Party $party, array $data, string $userId): array
    {
        return DB::transaction(function () use ($business, $party, $data, $userId) {
            $id = (string) $business->getKey();
            $key = strtolower((string) $data['form_key']);
            // The same form pressed twice at once.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['air.sale:'.$key]);

            if (($have = AirTicketSale::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $key)->first()) !== null) {
                return ['sale' => $have, 'change_paisa' => 0];
            }

            $supplier = self::own(Party::class, $id, $data['supplier_id'] ?? null, 'supplier');
            $airline = self::own(Airline::class, $id, $data['airline_id'] ?? null, 'airline');
            $group = blank($data['group_id'] ?? null) ? null : self::own(TravelGroup::class, $id, $data['group_id'], 'group');
            $rows = self::tickets($id, (array) $data['tickets']);

            if (empty($data['below_ok']) && collect($rows)->contains(fn (array $r) => $r['price_paisa'] < $r['cost_paisa'])) {
                throw new TicketException('below_cost', [], 'below_ok');
            }

            $sale = new AirTicketSale;
            $sale->forceFill(['business_id' => $id, 'party_id' => $party?->getKey(), 'supplier_id' => $supplier->getKey(), 'airline_id' => $airline->getKey(), 'group_id' => $group?->getKey(), 'form_key' => $key, 'created_by' => $userId]
                + array_intersect_key($data, array_flip(['kind', 'from_place', 'to_place', 'via', 'pnr', 'issued_on', 'note'])))->save();
            Suppliers::ensureRole($supplier);

            foreach ($rows as $i => $row) {
                (new AirTicket)->forceFill(['business_id' => $id, 'sale_id' => $sale->getKey(), 'no' => $i + 1, 'state' => AirTicket::ISSUED, 'departs_on' => $data['departs_on'] ?? null, 'returns_on' => $data['kind'] === 'one_way' ? null : ($data['returns_on'] ?? null)] + $row)->save();
            }

            [$voucher, $change] = TicketMoney::sold($business, $sale, array_map(fn (array $r) => [$r['price_paisa'], $r['cost_paisa']], $rows), ['day' => $sale->issued_on->toDateString(), 'key' => $key, 'notes' => mb_substr($sale->way().' '.implode(', ', array_column($rows, 'name')), 0, 200)] + $data, $userId);
            $sale->forceFill(['voucher_id' => $voucher->getKey()])->save();

            return ['sale' => $sale, 'change_paisa' => $change];
        });
    }

    /**
     * A ticket void on the day it was issued, or written by mistake (any day). The voucher is taken back; when other
     * tickets of the sale stay, it is written again without this one.
     *
     * @return int money the customer had paid for it with the sale: to be handed back
     *
     * @throws TicketException not_standing, void_day, events_first, others_first|\Throwable
     */
    public static function void(AirTicket $ticket, string $reason, bool $mistake, string $userId): int
    {
        return DB::transaction(function () use ($ticket, $reason, $mistake, $userId) {
            $sale = self::lock($ticket->sale_id);
            $row = $sale->tickets()->whereKey($ticket->getKey())->firstOrFail();

            if ($row->state !== AirTicket::ISSUED) {
                throw new TicketException('not_standing');
            }
            if (! $mistake && $sale->issued_on->toDateString() !== TicketMoney::today()) {
                throw new TicketException('void_day', [], 'mistake');
            }
            if (self::events([$row->getKey()])->isNotEmpty()) {
                throw new TicketException('events_first');
            }

            $business = Business::query()->findOrFail($sale->business_id);
            $old = Voucher::query()->withoutGlobalScope('business')->findOrFail($sale->voucher_id);
            $rest = $sale->tickets()->standing()->whereKeyNot($row->getKey())->get();

            if ($rest->isEmpty()) {
                // TicketKeeper marks the ticket.
                Vouchers::reverse($old, $reason, $userId);

                return (int) $old->paid_paisa;
            }
            if (self::events($rest->modelKeys())->contains(fn (AirTicketEvent $e) => $e->voucher_id !== null)) {
                throw new TicketException('others_first');
            }

            $sale->forceFill(['voucher_id' => null])->save();
            [$new, $back] = TicketMoney::less($business, $sale, $old, $rest->map(fn (AirTicket $t) => [$t->price_paisa, $t->cost_paisa])->values()->all(), $reason, $userId);
            $sale->forceFill(['voucher_id' => $new->getKey()])->save();
            self::markVoid($row, $reason, $userId);

            return $back;
        });
    }

    /** The voucher that stood for these tickets is gone (called by TicketKeeper too). */
    public static function markVoid(AirTicket $ticket, ?string $reason, ?string $userId): void
    {
        $ticket->forceFill(['state' => AirTicket::VOID, 'matched_at' => null, 'matched_by' => null])->save();
        (new AirTicketEvent)->forceFill(['business_id' => $ticket->business_id, 'ticket_id' => $ticket->getKey(), 'kind' => AirTicketEvent::VOIDED, 'day' => TicketMoney::today(), 'reason' => $reason === null ? null : mb_substr($reason, 0, 200), 'created_by' => $userId])->save();
        Audit::record('service.travel.ticket.void', $ticket, summary: __('air_tickets.audit.void', ['name' => $ticket->auditLabel()], 'bn'), meta: ['reason' => $reason], business: Business::query()->findOrFail($ticket->business_id));
    }

    /**
     * "মিলেছে": the ticket stands in the sheet of the airline with the same sum. Those of this supplier only.
     *
     * @param  list<string>  $ids  tickets that agree; the others of $shown do not (yet)
     * @param  list<string>  $shown
     * @return int how many changed
     */
    public static function match(Business $business, string $supplierId, array $ids, array $shown, string $userId): int
    {
        return DB::transaction(function () use ($business, $supplierId, $ids, $shown, $userId) {
            $rows = AirTicket::query()->withoutGlobalScope('business')->where('air_tickets.business_id', $business->getKey())->whereIn('id', array_filter($shown, Str::isUuid(...)))
                ->whereHas('sale', fn ($q) => $q->where('supplier_id', $supplierId))->standing()->orderBy('id')->lockForUpdate()->get();
            $changed = 0;

            foreach ($rows as $row) {
                $on = in_array((string) $row->getKey(), $ids, true);

                if ($on !== ($row->matched_at !== null)) {
                    $row->forceFill(['matched_at' => $on ? now() : null, 'matched_by' => $on ? $userId : null])->save();
                    $changed++;
                }
            }

            if ($changed > 0) {
                Audit::record('service.travel.ticket.matched', null, summary: __('air_tickets.audit.matched', ['n' => Display::number($changed)], 'bn'), meta: ['supplier_id' => $supplierId, 'count' => $changed], business: $business);
            }

            return $changed;
        });
    }

    /** The sale anew and locked until the transaction ends: always before a ticket or its events. */
    public static function lock(string $saleId): AirTicketSale
    {
        return AirTicketSale::query()->withoutGlobalScope('business')->whereKey($saleId)->lockForUpdate()->firstOrFail();
    }

    /** What stands on tickets, the oldest first. @param list<string> $ticketIds @return Collection<int, AirTicketEvent> */
    public static function events(array $ticketIds): Collection
    {
        return AirTicketEvent::query()->withoutGlobalScope('business')->standing()->whereIn('ticket_id', $ticketIds)->orderBy('created_at')->orderBy('id')->get();
    }

    /** Does another ticket that stands carry this number? Two people who write the same number wait for each other; call it in a transaction. */
    public static function numberTaken(string $businessId, string $number, ?string $but = null): bool
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['air.number:'.$businessId]);

        return AirTicket::query()->withoutGlobalScope('business')->where('business_id', $businessId)->standing()->where('ticket_number', $number)->when($but, fn ($q) => $q->whereKeyNot($but))->exists();
    }

    /**
     * @param  list<array<string, mixed>>  $given
     * @return list<array<string, mixed>> columns of air_tickets
     */
    private static function tickets(string $businessId, array $given): array
    {
        $rows = [];
        $numbers = [];

        foreach (array_values($given) as $i => $row) {
            $at = "tickets.$i.";
            $traveller = blank($row['traveller_id'] ?? null) ? null : self::own(Traveller::class, $businessId, $row['traveller_id'], 'traveller', $at.'traveller_id');
            $name = trim((string) ($row['name'] ?? '')) ?: (string) $traveller?->name;
            $number = $row['ticket_number'] ?? null;

            if ($name === '') {
                throw new TicketException('name', [], $at.'name');
            }
            if (($row['price_paisa'] ?? 0) <= 0) {
                throw new TicketException('price', [], $at.'price');
            }
            if (($row['cost_paisa'] ?? 0) <= 0) {
                throw new TicketException('cost', [], $at.'cost');
            }
            if ($number !== null && (isset($numbers[$number]) || self::numberTaken($businessId, $number))) {
                throw new TicketException('number_taken', ['number' => $number], $at.'ticket_number');
            }

            $numbers[(string) $number] = $number !== null;
            $numbers = array_filter($numbers);
            $rows[] = ['traveller_id' => $traveller?->getKey(), 'name' => mb_substr($name, 0, 120), 'ticket_number' => $number] + array_intersect_key($row, array_flip(['price_paisa', 'cost_paisa', 'fare_paisa', 'tax_paisa', 'commission_paisa']));
        }

        return $rows === [] ? throw new TicketException('no_tickets', [], 'tickets') : $rows;
    }

    /** A record of this business, or the refusal "not found". @template T @param class-string<T> $model @return T */
    private static function own(string $model, string $businessId, mixed $id, string $reason, ?string $field = null): object
    {
        return (Str::isUuid($id) ? $model::query()->withoutGlobalScope('business')->where('business_id', $businessId)->find($id) : null) ?? throw new TicketException($reason, [], $field ?? $reason.'_id');
    }
}
