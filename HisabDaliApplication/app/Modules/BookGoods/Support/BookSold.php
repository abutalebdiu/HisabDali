<?php

namespace App\Modules\BookGoods\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\Reports\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M66.01, M66.02 What was sold of the goods of a shop of books: sales less
 * what came back, after discounts, out of the common vouchers whatever way it
 * was sold (counter, memo, school), with what is left. Added by hand (batch 39).
 */
final class BookSold
{
    /**
     * Every good of these kinds that was sold in the period or stands in the shop.
     *
     * @param  list<string>  $kinds
     * @return Collection<int, array{good: BookGood, qty: float, paisa: int, left: float, worth: int}>
     */
    public static function rows(Business $b, ReportPeriod $p, array $kinds): Collection
    {
        $sums = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('book_goods as g', 'g.item_id', '=', 'l.item_id')
            ->where('g.business_id', $b->getKey())->whereIn('g.kind', $kinds)->where('v.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->whereIn('v.voucher_type', ['sale', 'sale_return'])
            ->whereBetween('v.voucher_date', [$p->from->toDateString(), $p->to->toDateString()])->groupBy('l.item_id')
            ->selectRaw("l.item_id, sum(case when v.voucher_type = 'sale' then l.qty_base else -l.qty_base end) as qty, sum((l.amount_paisa - coalesce(l.discount_paisa, 0)) * (case when v.voucher_type = 'sale' then 1 else -1 end)) as paisa")->get()->keyBy('item_id');

        return self::goods($b, $kinds)->map(fn (BookGood $g) => ['good' => $g, 'qty' => (float) ($sums[$g->item_id]->qty ?? 0), 'paisa' => (int) ($sums[$g->item_id]->paisa ?? 0), 'left' => $g->item->stockQty(), 'worth' => (int) ($g->item->stockCost?->value_paisa ?? 0)])
            ->filter(fn (array $r) => $r['qty'] != 0.0 || $r['paisa'] !== 0 || $r['left'] != 0.0)->values();
    }

    /** One line for each class or publisher: titles, sold, money, left, worth; classes in their order, publishers with the most money first. @param Collection<int, array<string, mixed>> $rows @return list<array{word: string, titles: int, qty: float, paisa: int, left: float, worth: int}> */
    public static function by(Collection $rows, string $what): array
    {
        $lines = $rows->groupBy(fn (array $r) => 'w'.$r['good']->{$what})->map(fn (Collection $of, string $key) => ['key' => substr($key, 1), 'titles' => $of->count(), 'qty' => (float) $of->sum('qty'), 'paisa' => (int) $of->sum('paisa'), 'left' => (float) $of->sum('left'), 'worth' => (int) $of->sum('worth')]);
        $lines = $what === 'class_key' ? $lines->sortBy(fn (array $l) => $l['key'] === '' ? 99 : array_search($l['key'], BookGood::CLASSES, true)) : $lines->sortBy([fn (array $x, array $y) => $y['paisa'] <=> $x['paisa'], fn (array $x, array $y) => $x['key'] <=> $y['key']]);

        return $lines->map(fn (array $l) => ['word' => $l['key'] === '' ? (string) __('book_goods.sold.none_'.$what) : ($what === 'class_key' ? (string) __('book_goods.class_words.'.$l['key']) : $l['key'])] + array_diff_key($l, ['key' => 1]))->values()->all();
    }

    /** In the shop and not sold for so many days: since the last sale, or since it came when none was sold. @param list<string> $kinds @return Collection<int, array{good: BookGood, left: float, last: ?string, days: int}> */
    public static function slow(Business $b, array $kinds): Collection
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $here = self::goods($b, $kinds)->filter(fn (BookGood $g) => $g->item->stockQty() > 0);
        $ids = $here->pluck('item_id')->all();
        $last = $ids === [] ? collect() : DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->where('v.voucher_type', 'sale')->whereIn('l.item_id', $ids)->groupBy('l.item_id')->selectRaw('l.item_id, max(v.voucher_date) as day')->pluck('day', 'item_id');
        $came = $ids === [] ? collect() : DB::table('stock_movements')->where('business_id', $b->getKey())->whereIn('item_id', $ids)->groupBy('item_id')->selectRaw('item_id, min(occurred_on) as day')->pluck('day', 'item_id');

        return $here->map(function (BookGood $g) use ($last, $came, $today) {
            $sold = isset($last[$g->item_id]) ? substr((string) $last[$g->item_id], 0, 10) : null;
            $since = $sold ?? (isset($came[$g->item_id]) ? substr((string) $came[$g->item_id], 0, 10) : $today->toDateString());

            return ['good' => $g, 'left' => $g->item->stockQty(), 'last' => $sold, 'days' => (int) CarbonImmutable::parse($since, 'Asia/Dhaka')->startOfDay()->diffInDays($today)];
        })->filter(fn (array $r) => $r['days'] >= BookSettings::get('slow_days'))->sortByDesc('days')->values();
    }

    /** At or below the level at which the shop wants to know, the emptiest first. @param list<string> $kinds @return Collection<int, BookGood> */
    public static function low(Business $b, array $kinds): Collection
    {
        return self::goods($b, $kinds)->filter(fn (BookGood $g) => $g->item->low_stock_qty !== null && $g->newer_item_id === null && in_array($g->item->stockState(), ['low', 'out'], true))->sortBy(fn (BookGood $g) => $g->item->stockQty())->values();
    }

    /** What the stock of the goods of a list cost, in paisa. @param array<string, mixed> $filters as BookShelf::query takes them */
    public static function worth(Business $b, array $filters): int
    {
        return (int) DB::table('item_costs')->whereIn('item_id', BookShelf::query($b, $filters)->reorder()->select('book_goods.item_id')->toBase())->sum('value_paisa');
    }

    /** @param list<string> $kinds @return Collection<int, BookGood> */
    private static function goods(Business $b, array $kinds): Collection
    {
        return BookShelf::query($b, ['kinds' => $kinds])->get();
    }
}
