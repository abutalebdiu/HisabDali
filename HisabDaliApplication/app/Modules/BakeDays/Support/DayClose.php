<?php

namespace App\Modules\BakeDays\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BakeDays\Models\BakeDayLine;
use App\Modules\BakeGoods\Models\BakeGood;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Support\BakeException;
use App\Modules\BakeGoods\Support\BakeSettings;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M67.02 The end of the day, and the only writer of bake_day_lines: he types
 * what is left of each good; what is missing is thrown away (damage, 5230) or
 * only counted wrongly (count difference, 5910), as he says, good by good. It
 * is written as ordinary stock papers (SA), taken back as any other. All or
 * nothing, once for a form. Added by hand (batch 40).
 */
final class DayClose
{
    /**
     * $rows by item id: left and seen (thousandths; seen is what the page said
     * should be there), way (waste, count or null), reason.
     *
     * @param  array<string, array{left: int, seen: int, way: ?string, reason: ?string}>  $rows
     * @return int papers written; 0 when all was as it should be
     *
     * @throws BakeException day, good, changed, way, more; those of the stock
     */
    public static function write(Business $b, string $formKey, string $day, ?string $storeId, array $rows, string $userId): int
    {
        return DB::transaction(function () use ($b, $formKey, $day, $storeId, $rows, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['bake_days:'.$b->getKey()]);
            // The business before the stock, as every voucher does: the counter goes on selling while the day is closed.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $again = BakeDayLine::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $formKey)->count();

            if ($again > 0) {
                return $again;
            }

            in_array($day, self::days(), true) || throw new BakeException('day', [], 'day', 'bake_days');
            $store = self::store($b, $storeId);
            $goods = BakeBook::made($b)->keyBy(fn (BakeGood $g) => (string) $g->item_id);
            $rows = array_filter($rows, fn (string $id) => isset($goods[$id]), ARRAY_FILTER_USE_KEY);
            $rows === [] && throw new BakeException('nothing', [], 'rows', 'bake_days');
            StockService::lockBalances($b, array_map(fn (string $id) => [$id, (string) $store->getKey()], array_keys($rows)));
            $now = DayFigures::of($b, array_keys($rows), $day, $day, (string) $store->getKey());
            $n = 0;

            foreach ($rows as $id => $r) {
                $item = $goods[$id]->item;
                $no = fn (string $reason, string $at, array $values = []) => new BakeException($reason, ['name' => $item->name] + $values, 'rows.'.$id.'.'.$at, 'bake_days');
                $should = $now[$id]['end'];
                // Sold or made since the page was opened: what he counted belongs to another figure.
                $should === $r['seen'] || throw $no('changed', 'left', ['now' => StockQty::text($item, Num::format($should, Num::QTY), $b)]);
                $gone = $should - $r['left'];

                if ($gone === 0) {
                    continue;
                }
                if ($gone < 0 && $r['way'] !== BakeDayLine::COUNT) {
                    throw $no('more', 'way', ['more' => StockQty::text($item, Num::format(-$gone, Num::QTY), $b)]);
                }
                if (! in_array($r['way'], [BakeDayLine::WASTE, BakeDayLine::COUNT], true)) {
                    throw $no('way', 'way', ['gone' => StockQty::text($item, Num::format($gone, Num::QTY), $b)]);
                }

                $waste = $r['way'] === BakeDayLine::WASTE;
                $reason = $waste ? (in_array($r['reason'], BakeDayLine::REASONS, true) ? $r['reason'] : throw $no('reason', 'reason')) : null;
                $entry = Adjustments::create($b, $waste ? 'damage' : ($gone > 0 ? 'adjust_out' : 'adjust_in'), [
                    'item_id' => $id, 'store_id' => (string) $store->getKey(), 'qty' => Num::format(abs($gone), Num::QTY), 'unit_id' => (string) $item->base_unit_id, 'date' => $day,
                    'reason' => (string) ($waste ? __('bake_days.paper_words.waste', ['reason' => __('bake_days.reasons.'.$reason)]) : __('bake_days.paper_words.count')),
                ], userId: $userId);
                (new BakeDayLine)->forceFill(['business_id' => $b->getKey(), 'stock_entry_id' => $entry->getKey(), 'item_id' => $id, 'day' => $day, 'way' => $r['way'], 'reason' => $reason, 'form_key' => $formKey, 'created_by' => $userId])->save();
                $n++;
            }

            return $n;
        });
    }

    /** Days the end can be written for: today and yesterday. @return list<string> */
    public static function days(): array
    {
        $today = CarbonImmutable::parse(BakeSettings::today());

        return array_map(fn (int $ago) => $today->subDays($ago)->toDateString(), range(0, (int) BakeSettings::get('close_days')));
    }

    /** The main store, or another of the shop that is in use. @throws BakeException store */
    public static function store(Business $b, mixed $id): StockLocation
    {
        if (blank($id)) {
            return Stores::ensureDefault($b);
        }

        return (is_string($id) && Str::isUuid($id) ? StockLocation::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->active()->find($id) : null) ?? throw new BakeException('store', [], 'store_id', 'bake_batches');
    }

    /**
     * Thrown away in some days: papers "damage" of made goods that stand, with
     * the reason of the page of the day where it was written there.
     *
     * @param  list<string>  $itemIds
     */
    public static function wasted(Business $b, array $itemIds, string $from, string $to): \Illuminate\Database\Query\Builder
    {
        return DB::table('stock_entries as e')->join('stock_entry_lines as l', 'l.stock_entry_id', '=', 'e.id')->leftJoin('bake_day_lines as d', 'd.stock_entry_id', '=', 'e.id')
            ->where('e.business_id', $b->getKey())->where('e.kind', 'damage')->where('e.status', 'posted')->whereBetween('e.entry_date', [$from, $to])->whereIn('l.item_id', $itemIds);
    }
}
