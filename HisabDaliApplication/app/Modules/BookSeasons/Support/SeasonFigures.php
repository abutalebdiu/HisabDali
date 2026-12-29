<?php

namespace App\Modules\BookSeasons\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\BookSeasons\Models\BookSeason;
use App\Modules\SchoolOrders\Support\OrderBook;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M66.04 What was bought, sold and sent back of the goods of a book shop in
 * some days, out of the common vouchers, and what the plan of a season comes
 * to. Nothing is stored. Quantities are thousandths of the smallest unit.
 * Added by hand (batch 40).
 */
final class SeasonFigures
{
    /**
     * By item: sold (sales less what came back), school (of that on orders of schools), bought, returned (to suppliers), sum (paisa, sold).
     *
     * @param  list<string>|null  $ids  null = every good of the shop
     * @return array<string, array{sold: int, school: int, bought: int, returned: int, sum: int}>
     */
    public static function moved(Business $b, string $from, string $to, ?array $ids = null): array
    {
        if ($ids === []) {
            return [];
        }

        // The bill of a school's order, or goods that came back of one.
        $school = 'exists (select 1 from quotation_links k join school_orders so on so.quotation_id = k.quotation_id where k.voucher_id = coalesce(v.ref_voucher_id, v.id))';

        return DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('book_goods as g', 'g.item_id', '=', 'l.item_id')
            ->where('g.business_id', $b->getKey())->where('v.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->whereIn('v.voucher_type', ['sale', 'sale_return', 'purchase', 'purchase_return'])
            ->whereBetween('v.voucher_date', [$from, $to])->when($ids !== null, fn ($q) => $q->whereIn('l.item_id', $ids))->groupBy('l.item_id')
            ->selectRaw("l.item_id,
                sum(case v.voucher_type when 'sale' then l.qty_base when 'sale_return' then -l.qty_base else 0 end) as sold,
                sum(case when v.voucher_type in ('sale', 'sale_return') and {$school} then case v.voucher_type when 'sale' then l.qty_base else -l.qty_base end else 0 end) as school,
                sum(case v.voucher_type when 'purchase' then l.qty_base else 0 end) as bought,
                sum(case v.voucher_type when 'purchase_return' then l.qty_base else 0 end) as returned,
                sum(case v.voucher_type when 'sale' then 1 when 'sale_return' then -1 else 0 end * (l.amount_paisa - coalesce(l.discount_paisa, 0))) as paisa")
            ->get()->mapWithKeys(fn (object $r) => [(string) $r->item_id => ['sold' => self::milli($r->sold), 'school' => self::milli($r->school), 'bought' => self::milli($r->bought), 'returned' => self::milli($r->returned), 'sum' => (int) $r->paisa]])->all();
    }

    /**
     * What the plan says of these goods, one row for each.
     *
     * @param  Collection<int, BookGood>  $goods  with item and stockCost
     * @return Collection<int, array{good: BookGood, last: ?int, have: int, asked: int, planned: ?int, note: ?string, sold: int, buy: int}> last: null when nothing was sold in those days a year before
     */
    public static function plan(Business $b, BookSeason $season, Collection $goods): Collection
    {
        $ids = $goods->pluck('item_id')->map(strval(...))->all();
        $before = self::moved($b, ...[...$season->yearBefore(), $ids]);
        $now = $season->stage() === 'before' ? [] : self::moved($b, ...[...$season->span(), $ids]);
        $asked = OrderBook::asked($b, $ids);
        $lines = $season->lines()->whereIn('item_id', $ids)->get()->keyBy('item_id');

        return $goods->map(function (BookGood $g) use ($before, $now, $asked, $lines) {
            $id = (string) $g->item_id;
            $planned = isset($lines[$id]) ? Num::parse((string) $lines[$id]->planned_qty, Num::QTY) : null;
            $have = self::have($g);
            // What is billed to schools was asked for apart from the plan.
            $sold = max(0, ($now[$id]['sold'] ?? 0) - ($now[$id]['school'] ?? 0));

            return ['good' => $g, 'last' => ($before[$id]['sold'] ?? 0) > 0 ? $before[$id]['sold'] : null, 'have' => $have, 'asked' => $asked[$id] ?? 0, 'planned' => $planned, 'note' => $lines[$id]->note ?? null, 'sold' => $sold,
                'buy' => max(0, max(0, (int) $planned - $sold) + ($asked[$id] ?? 0) - max(0, $have))];
        })->values();
    }

    /**
     * What is still to buy for the whole season, by publisher (words of the shop; '' = not written).
     *
     * @return array<string, list<array{good: BookGood, last: ?int, have: int, asked: int, planned: ?int, note: ?string, sold: int, buy: int}>>
     */
    public static function toBuy(Business $b, BookSeason $season): array
    {
        $ids = $season->lines()->where('planned_qty', '>', 0)->pluck('item_id')->map(strval(...))->merge(array_keys(OrderBook::asked($b)))->unique()->values()->all();
        $goods = $ids === [] ? collect() : BookShelf::query($b)->whereIn('book_goods.item_id', $ids)->get();
        $groups = self::plan($b, $season, $goods)->filter(fn (array $r) => $r['buy'] > 0)->groupBy(fn (array $r) => trim((string) $r['good']->publisher))->map(fn (Collection $c) => $c->values()->all())->all();
        uksort($groups, fn (string|int $x, string|int $y) => [(string) $x === '', (string) $x] <=> [(string) $y === '', (string) $y]);

        return $groups;
    }

    /**
     * The season as it goes: every good that was planned, bought or sold in it. What is out or nearly out first.
     *
     * @return Collection<int, array{good: BookGood, planned: ?int, bought: int, sold: int, returned: int, left: int, kept: int, short: bool}> kept: at most so much of what was bought in the season is still here
     */
    public static function season(Business $b, BookSeason $season): Collection
    {
        $moved = self::moved($b, ...$season->span());
        $planned = $season->lines()->pluck('planned_qty', 'item_id')->map(fn ($q) => Num::parse((string) $q, Num::QTY));
        $ids = array_values(array_unique([...array_keys($moved), ...$planned->keys()->map(strval(...))->all()]));

        return ($ids === [] ? collect() : BookShelf::query($b)->whereIn('book_goods.item_id', $ids)->get())->map(function (BookGood $g) use ($moved, $planned) {
            $m = $moved[(string) $g->item_id] ?? ['sold' => 0, 'bought' => 0, 'returned' => 0];
            $left = self::have($g);

            return ['good' => $g, 'planned' => $planned[(string) $g->item_id] ?? null, 'bought' => $m['bought'], 'sold' => $m['sold'], 'returned' => $m['returned'], 'left' => $left, 'kept' => max(0, min($left, $m['bought'] - $m['returned'])),
                'short' => in_array($g->item->stockState(), ['low', 'out'], true)];
        })->sortBy([fn (array $x, array $y) => $y['short'] <=> $x['short'], fn (array $x, array $y) => $y['sold'] <=> $x['sold']])->values();
    }

    /** What is in the shop of a good, in thousandths. */
    public static function have(BookGood $g): int
    {
        return Num::parse((string) ($g->item->stockCost?->qty_on_hand ?? $g->item->opening_qty ?? 0), Num::QTY);
    }

    private static function milli(mixed $qty): int
    {
        return Num::parse((string) ($qty ?? 0), Num::QTY);
    }
}
