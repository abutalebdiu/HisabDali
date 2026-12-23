<?php

namespace App\Modules\AirTickets\Support;

use App\Models\Business;
use App\Modules\AirTickets\Models\Airline;
use App\Modules\AirTickets\Models\AirTicket;
use App\Modules\AirTickets\Models\AirTicketEvent;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\Ledger\Support\Money;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M44.04 Reading air tickets: the lists, what a customer still owes for them, the account with one supplier, the text of a receipt. Writes nothing. Added by hand (batch 27). */
final class TicketBook
{
    public const SHOW = ['recent', 'day', 'soon', 'unpaid', 'back'];

    /** Days ahead of the list "travelling soon". */
    public static function soonDays(): int
    {
        return max(1, (int) config('hisabdali.air_tickets.soon_days', 7));
    }

    /** Tickets that can be written in one go. */
    public static function maxRows(): int
    {
        return max(1, (int) config('hisabdali.air_tickets.max_rows', 9));
    }

    /**
     * One list of sales. recent: the newest first; day: issued on one day; soon: somebody flies within the next days;
     * unpaid: something is still owed for it; back: void or given back.
     *
     * @param  array{show: string, day: string, airline: ?string, q: string}  $filters
     * @param  array<string, int>  $open  as open()
     */
    public static function sales(Business $business, array $filters, array $open = []): LengthAwarePaginator
    {
        $today = TicketMoney::today();
        $until = CarbonImmutable::parse($today)->addDays(self::soonDays())->toDateString();
        $flying = fn ($t) => $t->whereIn('air_tickets.state', [AirTicket::ISSUED, AirTicket::PART])->where(fn ($d) => $d->whereBetween('departs_on', [$today, $until])->orWhereBetween('returns_on', [$today, $until]));
        $words = trim($filters['q']);
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';

        return AirTicketSale::query()->withoutGlobalScope('business')->where('air_ticket_sales.business_id', $business->getKey())
            ->with(['party:id,name', 'airline:id,name', 'tickets', 'group:id,name'])
            ->when($filters['show'] === 'day', fn (Builder $q) => $q->where('issued_on', $filters['day']))
            ->when($filters['show'] === 'soon', fn (Builder $q) => $q->whereHas('tickets', $flying)
                ->orderByRaw("(select min(case when t.departs_on >= ? then t.departs_on else t.returns_on end) from air_tickets t where t.sale_id = air_ticket_sales.id and t.state in ('issued', 'part'))", [$today]))
            ->when($filters['show'] === 'unpaid', fn (Builder $q) => $q->whereIn('air_ticket_sales.id', array_keys($open)))
            ->when($filters['show'] === 'back', fn (Builder $q) => $q->whereHas('tickets', fn ($t) => $t->where('air_tickets.state', '!=', AirTicket::ISSUED)))
            ->when($filters['airline'], fn (Builder $q, string $id) => $q->where('airline_id', $id))
            ->when($words !== '', fn (Builder $q) => $q->where(fn ($w) => $w->whereRaw('lower(pnr) like ?', [$like])->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))
                ->orWhereHas('tickets', fn ($t) => $t->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(ticket_number) like ?', [$like])->orWhereHas('traveller', fn ($p) => $p->whereRaw('lower(name_bn) like ?', [$like])))))
            ->orderByDesc('issued_on')->orderByDesc('created_at')->paginate(30)->withQueryString();
    }

    /**
     * What is still owed for each sale, other days of its tickets included: sale id => paisa. Money of a customer
     * settles the oldest dues first, whatever it was given for: the same way as the list of dues (DuesBook), but in one
     * query and only for customers with tickets.
     *
     * @param  list<string>|null  $partyIds  null = every customer with a ticket
     * @return array<string, int>
     */
    public static function open(Business $business, ?array $partyIds = null): array
    {
        $id = (string) $business->getKey();
        $today = TicketMoney::today();
        // A reversed entry and its reversal are both left out.
        $lines = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->where('l.business_id', $id)->where('a.code', TicketMoney::DUE)
            ->where('l.entry_date', '<=', $today)->whereNull('e.reverses_entry_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id')->where('r.entry_date', '<=', $today))
            ->when($partyIds === null, fn ($q) => $q->whereIn('l.party_id', DB::table('air_ticket_sales')->where('business_id', $id)->whereNotNull('party_id')->select('party_id')), fn ($q) => $q->whereIn('l.party_id', $partyIds))
            ->selectRaw('l.debit, e.voucher_id, sum(l.credit) over (partition by l.party_id) as paid, sum(l.debit) over (partition by l.party_id order by l.entry_date, e.posted_at, l.line_no, l.id) as upto');
        $left = DB::query()->fromSub($lines, 'x')->join('vouchers as v', 'v.id', '=', 'x.voucher_id')->where('v.voucher_type', 'air_ticket')->whereRaw('x.debit > 0 and x.upto > x.paid')
            ->groupBy('x.voucher_id')->selectRaw('x.voucher_id, sum(least(x.debit, x.upto - x.paid)) as left_paisa')->pluck('left_paisa', 'voucher_id')->map(fn ($v) => (int) $v)->all();

        if ($left === []) {
            return [];
        }

        $ids = array_keys($left);
        $sales = AirTicketSale::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('voucher_id', $ids)->pluck('id', 'voucher_id')->all()
            + AirTicketEvent::query()->withoutGlobalScope('business')->where('air_ticket_events.business_id', $id)->whereIn('voucher_id', $ids)->join('air_tickets as t', 't.id', '=', 'air_ticket_events.ticket_id')->pluck('t.sale_id', 'voucher_id')->all();
        $out = [];

        foreach ($left as $voucher => $paisa) {
            if (isset($sales[$voucher])) {
                $out[(string) $sales[$voucher]] = ($out[(string) $sales[$voucher]] ?? 0) + $paisa;
            }
        }

        return $out;
    }

    /** Who sells tickets to the agency: how many tickets, what is owed (below zero: money that lies with them). @return Collection<int, object{id: string, name: string, tickets: int, unmatched: int}> */
    public static function suppliers(Business $business): Collection
    {
        return DB::table('air_ticket_sales as s')->join('parties as p', 'p.id', '=', 's.supplier_id')->join('air_tickets as t', 't.sale_id', '=', 's.id')->where('s.business_id', $business->getKey())->where('t.state', '!=', AirTicket::VOID)
            ->groupBy('p.id', 'p.name')->orderBy('p.name')->selectRaw('p.id, p.name, count(*) as tickets, count(*) filter (where t.matched_at is null) as unmatched')->get();
    }

    /**
     * The account with one supplier on 2010 over a time: what stood before, tickets, given back, paid, everything else, what stands after.
     * Above zero is owed to him, below zero lies with him (paid ahead, the balance of a portal).
     *
     * @return array{before: int, tickets: int, back: int, paid: int, other: int, after: int}
     */
    public static function account(Business $business, string $partyId, string $from, string $to): array
    {
        $base = fn () => DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->where('l.party_id', $partyId)->where('a.code', TicketMoney::PAYABLE);
        $before = (int) $base()->where('l.entry_date', '<', $from)->selectRaw('coalesce(sum(l.credit - l.debit), 0) as net')->value('net');
        $of = $base()->whereBetween('l.entry_date', [$from, $to])->groupBy('v.voucher_type')->selectRaw('v.voucher_type as type, sum(l.credit - l.debit) as net')->pluck('net', 'type')->map(fn ($v) => (int) $v);
        $sums = ['before' => $before, 'tickets' => $of['air_ticket'] ?? 0, 'back' => -($of['air_ticket_refund'] ?? 0), 'paid' => -($of['supplier_payment'] ?? 0)];

        return $sums + ['other' => (int) $of->sum() - $sums['tickets'] + $sums['back'] + $sums['paid'], 'after' => $before + (int) $of->sum()];
    }

    /**
     * Tickets of a supplier issued in a time, by day and number, to lay beside the sheet of the airline or BSP. Void ones stay out.
     *
     * @return Collection<int, AirTicket> each with "sums" (TicketChanges::sums)
     */
    public static function ofSupplier(Business $business, string $partyId, string $from, string $to, bool $unmatched = false): Collection
    {
        return AirTicket::query()->withoutGlobalScope('business')->join('air_ticket_sales as s', 's.id', '=', 'air_tickets.sale_id')->where('air_tickets.business_id', $business->getKey())->where('s.supplier_id', $partyId)->standing()
            ->whereBetween('s.issued_on', [$from, $to])->when($unmatched, fn ($q) => $q->whereNull('matched_at'))->orderBy('s.issued_on')->orderBy('air_tickets.ticket_number')->orderBy('air_tickets.id')->select('air_tickets.*')
            ->with(['sale.airline:id,name', 'events', 'matcher:id,name'])->get()->each(fn (AirTicket $t) => $t->setAttribute('sums', TicketChanges::sums($t)));
    }

    /** Airlines to pick from. @return array<string, string> */
    public static function airlines(Business $business, ?string $keep = null): array
    {
        return Airline::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where(fn ($q) => $q->where('status', 'active')->when($keep, fn ($w) => $w->orWhere('id', $keep)))->orderBy('name')->get()
            ->mapWithKeys(fn (Airline $a) => [(string) $a->getKey() => $a->label()])->all();
    }

    /**
     * What a customer gets as text: who sells, with the registration, the way, the days, the numbers and the real price; never what the airline took.
     *
     * @param  array{price: int, back: int, due: int}  $money
     */
    public static function text(Business $business, AirTicketSale $sale, array $money, ?string $locale = null): string
    {
        $t = fn (string $key, array $v = []) => (string) __('air_tickets.receipt.'.$key, $v, $locale);
        $lines = array_filter([$business->name, TravelSettings::licenceText($business, 'agency'), $t('title').($sale->voucher ? ' '.Display::digits((string) $sale->voucher->number) : ''),
            $t('airline').': '.$sale->airline->name, $t('way').': '.$sale->way(), filled($sale->pnr) ? 'PNR: '.$sale->pnr : null]);

        foreach ($sale->tickets->reject->isVoid() as $ticket) {
            $lines[] = '- '.$ticket->name.(filled($ticket->ticket_number) ? ', '.$t('number').' '.$ticket->ticket_number : '').self::days($ticket, $locale);
        }

        $lines[] = $t('price').': '.Money::show($money['price']);
        $money['back'] > 0 && $lines[] = $t('back').': '.Money::show($money['back']);
        $lines[] = $money['due'] > 0 ? $t('due').': '.Money::show($money['due']) : $t('no_due');

        return implode("\n", $lines);
    }

    private static function days(AirTicket $ticket, ?string $locale): string
    {
        return ($ticket->departs_on ? ', '.__('air_tickets.leaves', ['date' => Display::date($ticket->departs_on)], $locale) : '').($ticket->returns_on ? ', '.__('air_tickets.comes_back', ['date' => Display::date($ticket->returns_on)], $locale) : '');
    }
}
