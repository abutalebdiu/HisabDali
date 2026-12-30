<?php

namespace App\Modules\MedReturns\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ExpiryWatch\Support\Watch;
use App\Modules\Lots\Models\Lot;
use App\Modules\MedReturns\Models\MedReturn;
use App\Modules\MedReturns\Models\MedReturnLine;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M83.04 What the pages of returned medicine show: papers that wait or are settled, and lots that can be given back. Reads only. Added by hand (batch 46). */
final class ReturnList
{
    public const TABS = ['waiting', 'done', 'undone'];

    /** Papers of a tab, the longest waiting first, else the latest first. @return Builder<MedReturn> */
    public static function query(Business $b, string $tab, string $party = ''): Builder
    {
        $given = '(select coalesce(sum(l.qty_base), 0) from med_return_lines l where l.med_return_id = med_returns.id)';
        $said = "(select coalesce(sum(x.qty_base), 0) from med_return_answer_lines x join med_return_answers a on a.id = x.answer_id join vouchers v on v.id = a.voucher_id where a.med_return_id = med_returns.id and v.status = '".Voucher::POSTED."')";

        return Returns::of($b)->when(Str::isUuid($party), fn ($q) => $q->where('party_id', $party))
            ->whereHas('voucher', fn ($q) => $q->withoutGlobalScope('business')->where('status', $tab === 'undone' ? '!=' : '=', Voucher::POSTED))
            ->when($tab === 'waiting', fn ($q) => $q->whereRaw($given.' > '.$said)->orderBy('given_on')->orderBy('number'))
            ->when($tab === 'done', fn ($q) => $q->whereRaw($given.' <= '.$said))
            ->when($tab !== 'waiting', fn ($q) => $q->orderByDesc('given_on')->orderByDesc('number'));
    }

    /**
     * What each paper is: lines, what of it still waits and what it had cost.
     *
     * @param  iterable<MedReturn>  $papers  with lines
     * @return array<string, array{state: string, waits: int, cost: int, said: bool}> by paper
     */
    public static function figures(iterable $papers): array
    {
        $papers = collect($papers);
        $said = Returns::said($papers->map(fn (MedReturn $p) => (string) $p->getKey())->values()->all());
        $out = [];

        foreach ($papers as $paper) {
            [$waits, $cost, $any] = [0, 0, false];

            foreach ($paper->lines as $line) {
                $row = $said[(string) $line->getKey()] ?? null;
                $any = $any || $row !== null;
                $left = Num::parse((string) $line->qty_base, Num::QTY) - Num::parse((string) ($row->qty ?? '0'), Num::QTY);
                $waits += $left > 0 ? 1 : 0;
                $cost += (int) $line->cost_paisa - (int) ($row->cost ?? 0);
            }

            $out[(string) $paper->getKey()] = ['state' => ! $paper->stands() ? 'undone' : ($waits === 0 ? 'done' : ($any ? 'part' : 'waiting')), 'waits' => $waits, 'cost' => $cost, 'said' => $any];
        }

        return $out;
    }

    /** Companies with a paper: id => name. @return array<string, string> */
    public static function companies(Business $b): array
    {
        return DB::table('parties')->where('business_id', $b->getKey())->whereIn('id', Returns::of($b)->select('party_id'))->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Cost of what waits for an answer from each company, out of the ledger (1195): party id => paisa. @return array<string, int> */
    public static function waits(Business $b): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->where('a.code', MedReturnType::WAITS)->whereNotNull('l.party_id')
            ->groupBy('l.party_id')->selectRaw('l.party_id, sum(l.debit) - sum(l.credit) as net')->havingRaw('sum(l.debit) <> sum(l.credit)')->pluck('net', 'party_id')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Lots a paper can be written for, one row for each store it lies in, the
     * first to end on top: out of date and ending soon, or every lot when a
     * word is looked for (something spoilt). $f: company (as Goods::companies), q, lot.
     *
     * @param  array{company: string, q: string, lot: string}  $f
     * @return list<array{lot: Lot, store: string, store_name: string, qty: int, over: bool, units: array<string, string>, unit: string}>
     */
    public static function lots(Business $b, array $f, int $days, int $limit = 80): array
    {
        $today = Returns::today();
        $word = '%'.addcslashes($f['q'], '%_\\').'%';
        // The way of ExpiryWatch\Support\Watch::query(), and lots without a day on the packet when a word is looked for.
        $lots = Lot::query()->withoutGlobalScope('business')->select('lots.*', 'feed_goods.kind as good_kind', 'feed_goods.company_party_id as good_party_id', 'feed_goods.company_name as good_company')
            ->join('items', 'items.id', '=', 'lots.item_id')->join('feed_goods', 'feed_goods.item_id', '=', 'lots.item_id')
            ->where('lots.business_id', $b->getKey())->where('lots.status', Lot::OPEN)->where('lots.qty_balance', '>', 0)
            ->where(fn ($q) => $q->where(fn ($w) => $f['q'] !== '' ? $w->where('items.name', 'ilike', $word)->orWhere('lots.lot_no', 'ilike', $word) : $w->where('lots.expires_on', '<=', Watch::plus($today, $days)))
                ->when(Str::isUuid($f['lot']), fn ($w) => $w->orWhere('lots.id', $f['lot'])))
            ->when(Str::isUuid($f['company']), fn ($q) => $q->where(fn ($w) => $w->where('feed_goods.company_party_id', $f['company'])->orWhere('lots.party_id', $f['company'])))
            ->when(str_starts_with($f['company'], 'n:'), fn ($q) => $q->whereNull('feed_goods.company_party_id')->whereRaw('lower(feed_goods.company_name) = ?', [mb_strtolower(mb_substr($f['company'], 2))]))
            ->with(['item.baseUnit', 'item.packUnit', 'party'])
            ->when(Str::isUuid($f['lot']), fn ($q) => $q->orderByRaw('lots.id = ? desc', [$f['lot']]))->orderByRaw('lots.expires_on asc nulls last')->orderByRaw('lower(items.name)')->orderBy('lots.id')->limit($limit)->get();

        $units = ItemUnits::forMany($lots->pluck('item')->unique('id')->values(), $b);
        $stores = self::stores($b, $lots->modelKeys());
        $out = [];

        foreach ($lots as $lot) {
            foreach ($stores[(string) $lot->id] ?? [] as $store) {
                $out[] = ['lot' => $lot, 'store' => $store['id'], 'store_name' => $store['name'], 'qty' => $store['qty'], 'over' => $lot->isExpired($today), 'units' => $units[(string) $lot->item_id]['units'], 'unit' => (string) $lot->item->base_unit_id];
            }
        }

        return $out;
    }

    /** What lies where, in one query. @param list<string> $lots @return array<string, list<array{id: string, name: string, qty: int}>> */
    private static function stores(Business $b, array $lots): array
    {
        $out = [];

        foreach ($lots === [] ? [] : DB::table('lot_allocations as a')->join('stock_locations as s', 's.id', '=', 'a.stock_location_id')->where('s.business_id', $b->getKey())->whereIn('a.lot_id', $lots)
            ->groupBy('a.lot_id', 's.id', 's.name')->havingRaw('sum(a.qty_base) > 0')->orderBy('s.name')->selectRaw('a.lot_id, s.id, s.name, sum(a.qty_base) as qty')->get() as $r) {
            $out[(string) $r->lot_id][] = ['id' => (string) $r->id, 'name' => (string) $r->name, 'qty' => Num::parse((string) $r->qty, Num::QTY)];
        }

        return $out;
    }

    /** Why a lot is given back, when nobody has said it. */
    public static function why(bool $over): string
    {
        return $over ? MedReturnLine::WHY[0] : MedReturnLine::WHY[1];
    }
}
