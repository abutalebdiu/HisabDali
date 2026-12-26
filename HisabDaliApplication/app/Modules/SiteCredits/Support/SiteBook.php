<?php

namespace App\Modules\SiteCredits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Support\BuildUnits;
use App\Modules\FarmerCredits\Support\FarmerBook;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M64.02 What was taken for a site, what came back, what was paid for it and
 * what is owed, worked out from the vouchers each time; nothing is stored.
 *
 *  - Owed for a site = its sales that stand, less what was paid with the sale,
 *    less what collections were set against these very sales, less goods that
 *    came back to the due. Below zero: the site is ahead.
 *  - What the customer owes in the books (1100) less all sites is what is for
 *    no site: other sales, money not set against anything, older balances.
 *    So sites and that rest are always the whole debt (tested).
 *
 * Added by hand (batch 38).
 */
final class SiteBook
{
    /**
     * Everything that moved for some sites, by day.
     *
     * @param  list<string>  $siteIds
     * @return list<array{site: string, day: string, at: string, type: string, voucher_id: string, number: string, sale_id: string, sum: int, change: int, cash: int}>  sum: worth of the paper; change: of what is owed; cash: money that came in (below zero: went back)
     */
    public static function moves(Business $b, array $siteIds, ?string $from = null, ?string $to = null): array
    {
        $sales = $siteIds === [] ? collect() : DB::table('site_sales as s')->join('vouchers as v', 'v.id', '=', 's.voucher_id')->where('s.business_id', $b->getKey())->whereIn('s.customer_site_id', $siteIds)->where('v.status', Voucher::POSTED)
            ->get(['s.customer_site_id as site', 'v.id', 'v.number', 'v.voucher_date', 'v.created_at', 'v.party_id', 'v.total_paisa', 'v.due_paisa'])->keyBy('id');
        $rows = [];
        $row = function (object $sale, string $type, object $v, int $sum, int $change) use (&$rows) {
            $rows[] = ['site' => (string) $sale->site, 'day' => substr((string) $v->voucher_date, 0, 10), 'at' => (string) $v->created_at, 'type' => $type, 'voucher_id' => (string) $v->id, 'number' => (string) $v->number, 'sale_id' => (string) $sale->id, 'sum' => $sum, 'change' => $change, 'cash' => $type === 'sale' || $type === 'sale_return' ? $sum - $change : ($type === 'collection' ? -$change : 0)];
        };

        foreach ($sales as $sale) {
            $row($sale, 'sale', $sale, (int) $sale->total_paisa, (int) $sale->due_paisa);
        }
        foreach ($sales->isEmpty() ? [] : DB::table('vouchers')->where('business_id', $b->getKey())->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', $sales->keys())->get(['id', 'number', 'voucher_date', 'created_at', 'ref_voucher_id', 'total_paisa', 'due_paisa']) as $v) {
            $row($sales[(string) $v->ref_voucher_id], 'sale_return', $v, -(int) $v->total_paisa, -(int) $v->due_paisa);
        }
        foreach ($sales->isEmpty() ? [] : DB::table('vouchers')->where('business_id', $b->getKey())->whereIn('voucher_type', SalesBook::CLOSERS)->where('status', Voucher::POSTED)->whereIn('party_id', $sales->pluck('party_id')->unique()->values())->get(['id', 'number', 'voucher_type', 'voucher_date', 'created_at', 'meta']) as $v) {
            foreach ((array) (json_decode((string) $v->meta, true)['allocations'] ?? []) as $a) {
                if (($sale = $sales->get((string) ($a['voucher_id'] ?? ''))) !== null && (int) ($a['amount_paisa'] ?? 0) !== 0) {
                    $row($sale, (string) $v->voucher_type, $v, -(int) $a['amount_paisa'], -(int) $a['amount_paisa']);
                }
            }
        }

        $rows = array_filter($rows, fn (array $r) => ($from === null || $r['day'] >= $from) && ($to === null || $r['day'] <= $to));
        usort($rows, fn (array $x, array $y) => [$x['day'], $x['at'], $x['number']] <=> [$y['day'], $y['at'], $y['number']]);

        return $rows;
    }

    /**
     * Sums of some sites.
     *
     * @param  Collection<int, CustomerSite>  $sites
     * @return array<string, array{given: int, back: int, goods: int, paid: int, left: int, oldest: ?string, open: array<string, int>}> by site id; oldest = day of the oldest sale with something open; open by sale id
     */
    public static function figures(Business $b, Collection $sites): array
    {
        $out = $sites->mapWithKeys(fn (CustomerSite $s) => [(string) $s->getKey() => ['given' => 0, 'back' => 0, 'goods' => 0, 'paid' => 0, 'left' => 0, 'oldest' => null, 'open' => []]])->all();
        $days = [];

        foreach (self::moves($b, array_map(strval(...), array_keys($out))) as $m) {
            $of = &$out[$m['site']];
            $m['type'] === 'sale' && $of['given'] += $m['sum'];
            $m['type'] === 'sale_return' && $of['back'] -= $m['sum'];
            $of['left'] += $m['change'];
            $of['open'][$m['sale_id']] = ($of['open'][$m['sale_id']] ?? 0) + $m['change'];
            $m['type'] === 'sale' && $days[$m['sale_id']] = $m['day'];
            unset($of);
        }

        foreach ($out as &$of) {
            $of['goods'] = $of['given'] - $of['back'];
            $of['paid'] = $of['goods'] - $of['left'];
            $of['open'] = array_filter($of['open']);
            $late = array_intersect_key($days, array_filter($of['open'], fn (int $n) => $n > 0));
            $of['oldest'] = $late === [] ? null : min($late);
        }

        return $out;
    }

    /**
     * Who owes, by customer and by site, what stands longest first.
     *
     * @return list<array{party: Party, owed: int, none: int, oldest: ?string, sites: list<array{site: CustomerSite, of: array<string, mixed>}>}>
     */
    public static function customers(Business $b, string $q = '', bool $all = false, ?string $partyId = null): array
    {
        $sites = Sites::query($b)->when($partyId, fn ($w) => $w->where('party_id', $partyId))->with(['party', 'receiver'])->orderBy('created_at')->get()->filter(fn (CustomerSite $s) => $s->party !== null);
        $sums = self::figures($b, $sites);
        $owed = SalesBook::receivables((string) $b->getKey(), $sites->pluck('party_id')->unique()->map(strval(...))->values()->all());
        $q = mb_strtolower(trim($q));
        $out = [];

        foreach ($sites->groupBy('party_id') as $partyId => $of) {
            $party = $of->first()->party;

            if ($q !== '' && ! str_contains(mb_strtolower($party->name), $q) && ! $of->contains(fn (CustomerSite $s) => str_contains(mb_strtolower($s->name), $q))) {
                continue;
            }

            $rows = $of->map(fn (CustomerSite $s) => ['site' => $s, 'of' => $sums[(string) $s->getKey()]])->filter(fn (array $r) => $all || $r['site']->isOpen() || $r['of']['left'] !== 0)->sortBy(fn (array $r) => [$r['of']['oldest'] ?? '9', -$r['of']['left']])->values()->all();
            $total = $owed[(string) $partyId] ?? 0;
            $out[] = ['party' => $party, 'owed' => $total, 'none' => $total - array_sum(array_map(fn (array $r) => $r['of']['left'], $of->map(fn (CustomerSite $s) => ['of' => $sums[(string) $s->getKey()]])->all())), 'oldest' => min(array_filter(array_map(fn (array $r) => $r['of']['oldest'], $rows)) ?: ['9']), 'sites' => $rows];
        }

        usort($out, fn (array $x, array $y) => [$x['owed'] > 0 ? 0 : 1, $x['oldest'], -$x['owed']] <=> [$y['owed'] > 0 ? 0 : 1, $y['oldest'], -$y['owed']]);

        return array_map(fn (array $r) => ['oldest' => $r['oldest'] === '9' ? null : $r['oldest']] + $r, $out);
    }

    /**
     * What was taken for a site, less what came back: by goods, and in all by
     * kind (rod in tons, cement in bags, bricks in thousands).
     *
     * @return array{items: list<array{name: string, said: string}>, kinds: list<array{name: string, said: string}>}
     */
    public static function goods(Business $b, string $siteId): array
    {
        $rows = DB::table('site_sales as s')->join('vouchers as v', 'v.id', '=', 's.voucher_id')->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id')->where('s.business_id', $b->getKey())->where('s.customer_site_id', $siteId)->where('v.status', Voucher::POSTED)->where('l.line_kind', VoucherLine::ITEM)->groupBy('l.item_id')->selectRaw('l.item_id, sum(l.qty_base) as qty')->pluck('qty', 'item_id');
        $back = DB::table('site_sales as s')->join('vouchers as v', 'v.ref_voucher_id', '=', 's.voucher_id')->join('voucher_lines as l', 'l.voucher_id', '=', 'v.id')->where('s.business_id', $b->getKey())->where('s.customer_site_id', $siteId)->where('v.voucher_type', 'sale_return')->where('v.status', Voucher::POSTED)->where('l.line_kind', VoucherLine::ITEM)->groupBy('l.item_id')->selectRaw('l.item_id, sum(l.qty_base) as qty')->pluck('qty', 'item_id');
        $items = Item::query()->withoutGlobalScope('business')->whereIn('id', $rows->keys())->where('item_type', '!=', 'service')->with(['baseUnit', 'packUnit'])->orderBy('name')->get();
        $kinds = BuildGood::query()->withoutGlobalScope('business')->whereIn('item_id', $rows->keys())->pluck('kind', 'item_id');
        $out = ['items' => [], 'kinds' => []];
        $sums = [];

        foreach ($items as $item) {
            $milli = Num::parse((string) $rows[(string) $item->getKey()], Num::QTY) - Num::parse((string) ($back[(string) $item->getKey()] ?? '0'), Num::QTY);
            $out['items'][] = ['name' => $item->name, 'said' => BuildUnits::spoken($item, Num::format($milli, 3))];
            $kind = $kinds[(string) $item->getKey()] ?? null;

            if ($kind !== null) {
                $sums[$kind.'|'.$item->base_unit_id.'|'.$item->pack_unit_id.'|'.$item->pack_factor] ??= ['kind' => $kind, 'item' => $item, 'milli' => 0, 'n' => 0];
                $sums[$kind.'|'.$item->base_unit_id.'|'.$item->pack_unit_id.'|'.$item->pack_factor]['milli'] += $milli;
                $sums[$kind.'|'.$item->base_unit_id.'|'.$item->pack_unit_id.'|'.$item->pack_factor]['n']++;
            }
        }

        // One rod alone needs no "rod in all".
        $out['kinds'] = array_values(array_map(fn (array $s) => ['name' => (string) __('build_goods.options.kind.'.$s['kind']), 'said' => BuildUnits::spoken($s['item'], Num::format($s['milli'], 3))], array_filter($sums, fn (array $s) => $s['n'] > 1)));

        return $out;
    }

    /**
     * One site day by day, the oldest first, with what is owed after each.
     *
     * @return list<array{day: string, type: string, what: string, said: string, voucher_id: string, sale_id: string, number: string, link: bool, sum: int, cash: int, change: int, left: int}>
     */
    public static function statement(Business $b, CustomerSite $site): array
    {
        $moves = self::moves($b, [(string) $site->getKey()]);
        $said = FarmerBook::said(Voucher::query()->withoutGlobalScope('business')->whereIn('id', array_unique(array_column($moves, 'voucher_id')))->get()->keyBy(fn (Voucher $v) => (string) $v->getKey()));
        $left = 0;

        return array_map(function (array $m) use ($said, &$left) {
            $left += $m['change'];

            return ['what' => (string) __('site_credits.whats.'.(in_array($m['type'], ['sale', 'sale_return', 'collection'], true) ? $m['type'] : 'other')), 'said' => $said[$m['voucher_id']] ?? '', 'link' => VoucherAccess::canView($m['type']), 'left' => $left] + $m;
        }, $moves);
    }

    /**
     * Goods and money of each site by month.
     *
     * @return array{rows: list<array{month: string, site: CustomerSite, given: int, back: int, cash: int}>, given: int, back: int, cash: int}
     */
    public static function months(Business $b, string $from, string $to, string $party = ''): array
    {
        $sites = Sites::query($b)->with('party')->when($party !== '', fn ($q) => $q->where('party_id', $party))->get()->keyBy(fn (CustomerSite $s) => (string) $s->getKey());
        $rows = [];

        foreach (self::moves($b, array_map(strval(...), $sites->keys()->all()), $from, $to) as $m) {
            $key = substr($m['day'], 0, 7).'|'.$m['site'];
            $rows[$key] ??= ['month' => substr($m['day'], 0, 7), 'site' => $sites[$m['site']], 'given' => 0, 'back' => 0, 'cash' => 0];
            $m['type'] === 'sale' && $rows[$key]['given'] += $m['sum'];
            $m['type'] === 'sale_return' && $rows[$key]['back'] -= $m['sum'];
            $rows[$key]['cash'] += $m['cash'];
        }

        usort($rows, fn (array $x, array $y) => [$y['month'], $y['given']] <=> [$x['month'], $x['given']]);

        return ['rows' => $rows, 'given' => array_sum(array_column($rows, 'given')), 'back' => array_sum(array_column($rows, 'back')), 'cash' => array_sum(array_column($rows, 'cash'))];
    }
}
