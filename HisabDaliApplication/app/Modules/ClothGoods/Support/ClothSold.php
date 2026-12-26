<?php

namespace App\Modules\ClothGoods\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ClothGoods\Models\ClothVariant;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M62.01 What was sold of the clothes, by good, size, colour and design:
 * sales less what came back, after discounts, out of the common vouchers
 * whatever way it was sold (memo, counter, online order). Only figures of the
 * shop itself: what stands long, and what sold more than is left. Added by
 * hand (batch 37).
 */
final class ClothSold
{
    public const BY = ['good', 'size', 'colour', 'design'];

    /**
     * @return array{rows: Collection<int, array{variant: ClothVariant, qty: float, paisa: int, left: float}>, paisa: int, qty: string}
     */
    public static function of(Business $b, ReportPeriod $p, ?string $goodId = null): array
    {
        $sums = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('cloth_variants as c', 'c.item_id', '=', 'l.item_id')
            ->where('c.business_id', $b->getKey())->where('v.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->whereIn('v.voucher_type', ['sale', 'sale_return'])
            ->whereBetween('v.voucher_date', [$p->from->toDateString(), $p->to->toDateString()])->when($goodId, fn ($q) => $q->where('c.cloth_good_id', $goodId))->groupBy('l.item_id')
            ->selectRaw("l.item_id, sum(case when v.voucher_type = 'sale' then l.qty_base else -l.qty_base end) as qty, sum((l.amount_paisa - coalesce(l.discount_paisa, 0)) * (case when v.voucher_type = 'sale' then 1 else -1 end)) as paisa")->get()->keyBy('item_id');
        $rows = self::variants($b, $goodId)->map(fn (ClothVariant $v) => ['variant' => $v, 'qty' => (float) ($sums[$v->item_id]->qty ?? 0), 'paisa' => (int) ($sums[$v->item_id]->paisa ?? 0), 'left' => $v->item->stockQty()]);

        return ['rows' => $rows, 'paisa' => (int) $rows->sum('paisa'), 'qty' => self::qty($rows)];
    }

    /** One line for each good, size, colour or design that was sold or came back, the most money first. @param Collection<int, array<string, mixed>> $rows @return list<array{word: string, qty: string, paisa: int}> */
    public static function by(Collection $rows, string $what): array
    {
        return $rows->filter(fn (array $r) => $r['qty'] != 0.0 || $r['paisa'] !== 0)->groupBy(fn (array $r) => 'w'.($what === 'good' ? $r['variant']->good->name : $r['variant']->{$what}))
            ->map(fn (Collection $of, string $word) => ['word' => substr($word, 1), 'qty' => self::qty($of), 'paisa' => (int) $of->sum('paisa')])->sortByDesc('paisa')->values()->all();
    }

    /** In use and sold more in this time than is left now, the widest gap first. @param Collection<int, array<string, mixed>> $rows */
    public static function again(Collection $rows): Collection
    {
        return $rows->filter(fn (array $r) => $r['variant']->active() && $r['qty'] > 0 && $r['left'] < $r['qty'])->sortByDesc(fn (array $r) => $r['qty'] - $r['left'])->values();
    }

    /**
     * In the store, and not sold for so many days: since the last sale, or
     * since it first came when none was sold.
     *
     * @return Collection<int, array{variant: ClothVariant, left: float, last: ?string, days: int}>
     */
    public static function slow(Business $b, ?string $goodId = null): Collection
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $here = self::variants($b, $goodId)->filter(fn (ClothVariant $v) => $v->active() && $v->item->stockQty() > 0);
        $ids = $here->pluck('item_id')->all();
        $last = $ids === [] ? collect() : DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->where('v.voucher_type', 'sale')->whereIn('l.item_id', $ids)->groupBy('l.item_id')->selectRaw('l.item_id, max(v.voucher_date) as day')->pluck('day', 'item_id');
        $came = $ids === [] ? collect() : DB::table('stock_movements')->where('business_id', $b->getKey())->whereIn('item_id', $ids)->groupBy('item_id')->selectRaw('item_id, min(occurred_on) as day')->pluck('day', 'item_id');

        return $here->map(function (ClothVariant $v) use ($last, $came, $today) {
            $sold = isset($last[$v->item_id]) ? substr((string) $last[$v->item_id], 0, 10) : null;
            $since = $sold ?? (isset($came[$v->item_id]) ? substr((string) $came[$v->item_id], 0, 10) : $today->toDateString());

            return ['variant' => $v, 'left' => $v->item->stockQty(), 'last' => $sold, 'days' => (int) CarbonImmutable::parse($since, 'Asia/Dhaka')->startOfDay()->diffInDays($today)];
        })->filter(fn (array $r) => $r['days'] >= ClothSettings::slowDays())->sortByDesc('days')->values();
    }

    /** "১২ পিস, ৫ গজ": each unit apart. @param Collection<int, array<string, mixed>> $rows */
    public static function qty(Collection $rows): string
    {
        return $rows->groupBy(fn (array $r) => $r['variant']->item->unitSymbol())->map(fn (Collection $of, string $unit) => ['n' => (float) $of->sum('qty'), 'unit' => $unit])->filter(fn (array $u) => $u['n'] != 0.0)->map(fn (array $u) => Display::quantity($u['n']).' '.$u['unit'])->implode(', ') ?: Display::number(0);
    }

    /** @return Collection<int, ClothVariant> */
    private static function variants(Business $b, ?string $goodId): Collection
    {
        return ClothVariant::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->when($goodId, fn ($q) => $q->where('cloth_good_id', $goodId))->with(['good', 'item.baseUnit', 'item.stockCost'])->orderBy('created_at')->orderBy('id')->get();
    }
}
