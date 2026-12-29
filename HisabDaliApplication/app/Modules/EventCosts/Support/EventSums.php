<?php

namespace App\Modules\EventCosts\Support;

use App\Models\Business;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventTeams\Models\EventTeamJob;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M68.04 What an event cost, read from the ledger by its operation, whatever
 * page wrote it: the form here, the page of expenses, a purchase of what is
 * not kept in stock, goods out of the stock. An entry and its reversal cancel
 * each other and are left out of the list. Who may not see costs gets only
 * what he wrote himself ($own = his user id). No income and no profit here
 * (M68.06). Reads only. Added by hand (batch 40).
 */
final class EventSums
{
    /** Null = everything may be seen, else the id of the person whose own entries are shown. */
    public static function own(): ?string
    {
        return Access::allows('service.events.cost.view') ? null : (string) auth()->id();
    }

    /** What goods out of the stock cost is for who sees all costs, or what goods cost on the pages of purchases and of the stock; who took them out himself sees how much, not for how much. */
    public static function hidesStock(): bool
    {
        return ! Access::allowsAny(['service.events.cost.view', 'core.purchase.purchase.view', 'core.inventory.stock.view']);
    }

    /** Which kind an account is. */
    public static function kind(string $code): string
    {
        return (string) (array_search($code, Costs::KINDS, true) ?: 'other');
    }

    /** @param list<string> $operationIds @return array<string, array<string, int>> operation id => kind => paisa, with "cost" the sum */
    public static function sums(string $businessId, array $operationIds, ?string $own = null): array
    {
        $out = array_fill_keys($operationIds, self::none());

        foreach (self::base($businessId, $own)->whereIn('ll.operation_id', $operationIds)->groupBy('ll.operation_id', 'a.code')->selectRaw('ll.operation_id::text as op, a.code, sum(ll.debit) - sum(ll.credit) as net')->get() as $r) {
            $out[$r->op][self::kind((string) $r->code)] += (int) $r->net;
            $out[$r->op]['cost'] += (int) $r->net;
        }

        return $out;
    }

    /** By heading, the largest first. @return list<array{code: string, name: string, paisa: int}> */
    public static function accounts(EventBooking $booking, ?string $own = null): array
    {
        $name = app()->getLocale() === 'en' ? 'a.name_en' : 'a.name_bn';

        return self::base((string) $booking->business_id, $own)->where('ll.operation_id', $booking->operation_id)->groupBy('a.code', $name)->havingRaw('sum(ll.debit) - sum(ll.credit) <> 0')->selectRaw("a.code, {$name} as name, sum(ll.debit) - sum(ll.credit) as net")->orderByDesc('net')->get()
            ->map(fn ($r) => ['code' => (string) $r->code, 'name' => (string) $r->name, 'paisa' => (int) $r->net])->all();
    }

    /** What stands, the latest first; paisa null = he may not know what it cost (hidesStock). @return Collection<int, array{day: string, paisa: ?int, kind: string, said: string, what: string, party: string, number: string, owed: int, url: ?string}> */
    public static function lines(EventBooking $booking, ?string $own = null): Collection
    {
        $hidden = $own !== null && self::hidesStock();
        $rows = self::base((string) $booking->business_id, $own, true)->where('ll.operation_id', $booking->operation_id)->leftJoin('parties as p', 'p.id', '=', 'v.party_id')
            ->whereNull('e.reverses_entry_id')->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('ledger_entries as o')->whereColumn('o.reverses_entry_id', 'e.id'))
            ->groupBy('e.id', 'e.entry_date', 'e.posted_at', 'v.id', 'v.voucher_type', 'v.number', 'v.notes', 'v.due_paisa', 'p.name', 'a.id', 'a.code')->orderByDesc('e.entry_date')->orderByDesc('e.posted_at')->limit((int) CostSettings::get('lines_most'))
            ->selectRaw('e.entry_date::text as day, v.id::text as voucher_id, v.voucher_type, v.number, v.notes, v.due_paisa, p.name as party, a.id::text as account_id, a.code, sum(ll.debit) - sum(ll.credit) as net')->get();
        $ids = $rows->pluck('voucher_id')->filter()->unique()->values();
        $words = DB::table('voucher_lines as l')->leftJoin('items as i', 'i.id', '=', 'l.item_id')->whereIn('l.voucher_id', $ids)->whereIn('l.line_kind', ['account', 'item'])->groupBy('l.voucher_id')
            ->selectRaw("l.voucher_id::text as id, string_agg(coalesce(nullif(l.description, ''), i.name), ', ' order by l.line_no) as said")->pluck('said', 'id');

        return $rows->map(fn (object $r) => [
            'day' => (string) $r->day, 'paisa' => $hidden && $r->voucher_type === 'event_use' ? null : (int) $r->net, 'kind' => self::kind((string) $r->code), 'said' => mb_strimwidth((string) (($words[$r->voucher_id] ?? null) ?: $r->notes), 0, 140, '…'), 'what' => $r->voucher_type === null ? '' : Vouchers::label((string) $r->voucher_type),
            // Whose wages stand on another page is told there, to who may see them.
            'party' => in_array($r->voucher_type, ['expense', 'purchase'], true) ? (string) $r->party : '', 'number' => (string) $r->number, 'owed' => $r->voucher_type === 'expense' ? (int) $r->due_paisa : 0,
            'url' => match (true) {
                $r->voucher_id === null => null,
                in_array($r->voucher_type, ['expense', 'event_use'], true) => route('panel.event_costs.show', $r->voucher_id),
                default => VoucherAccess::canView((string) $r->voucher_type) ? route('panel.vouchers.show', $r->voucher_id) : null,
            },
        ]);
    }

    /** Agreed with teams and no bill yet. @param list<string> $operationIds @return array<string, int> operation id => paisa */
    public static function agreed(array $operationIds): array
    {
        return EventTeamJob::query()->withoutGlobalScope('business')->whereIn('operation_id', $operationIds)->where('state', '!=', EventTeamJob::OFF)->unbilled()->groupBy('operation_id')->selectRaw('operation_id::text as op, sum(coalesce(agreed_paisa, 0)) as paisa')->pluck('paisa', 'op')->map(fn ($n) => (int) $n)->filter()->all();
    }

    /** What these are owed altogether (2010). @param list<string> $partyIds @return array<string, int> party id => paisa */
    public static function owedTo(Business $business, array $partyIds): array
    {
        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->where('ll.business_id', $business->getKey())->where('a.code', '2010')->whereIn('ll.party_id', $partyIds)->groupBy('ll.party_id')
            ->selectRaw('ll.party_id::text as party, sum(ll.credit) - sum(ll.debit) as owed')->pluck('owed', 'party')->map(fn ($n) => (int) $n)->filter()->all();
    }

    /** @return array<string, int> */
    public static function none(): array
    {
        return array_fill_keys([...array_keys(Costs::KINDS), 'cost'], 0);
    }

    /** Lines on headings of cost that carry the operation of an event. $all: also own goods whose cost this person may not know (their sums must not be shown). */
    public static function base(string $businessId, ?string $own = null, bool $all = false): Builder
    {
        return DB::table('ledger_lines as ll')->join('accounts as a', 'a.id', '=', 'll.account_id')->join('ledger_entries as e', 'e.id', '=', 'll.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('ll.business_id', $businessId)->whereNotNull('ll.operation_id')->where('a.account_type', 'expense')->where('ll.is_closing', false)->when($own !== null, fn (Builder $q) => $q->where('v.created_by', $own))
            ->when(! $all && $own !== null && self::hidesStock(), fn (Builder $q) => $q->where('v.voucher_type', '!=', 'event_use'));
    }
}
