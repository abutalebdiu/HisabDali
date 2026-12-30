<?php

namespace App\Modules\Stock\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\Items\Models\Item;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The units a quantity of an item can be entered in, each with its factor
 * to the item's base unit (BR-UNIT-01, BR-NUM-02): the base unit itself,
 * the item's own larger unit (pack, such as 1 বস্তা = 50 কেজি, BN-11), and
 * every other unit of the same dimension that has a value in force for this
 * business (মণ, গ্রাম, টন ...; UnitConversion::resolve). A unit with no
 * known value is not offered (MSG-M04.03-03).
 */
final class ItemUnits
{
    /**
     * @return array<string, array{label: string, factor: int, key: string}> unit id => label, factor in millionths, key
     */
    public static function options(Item $item, Business $business, ?string $date = null): array
    {
        return self::own($item) + self::others($item, $business, $date);
    }

    /** The two units of the item itself: base unit and larger unit. @return array<string, array{label: string, factor: int, key: string}> */
    private static function own(Item $item): array
    {
        $en = app()->getLocale() === 'en';
        $base = $item->baseUnit;
        $options = [];

        if ($base) {
            $options[(string) $base->id] = ['label' => $en ? $base->name_en : $base->name_bn, 'factor' => 1000000, 'key' => $base->key];
        }

        if ($item->pack_unit_id && $item->pack_factor && $item->packUnit) {
            $pack = $item->packUnit;
            $factor = Num::parse((string) $item->pack_factor, Num::FACTOR);
            $options[(string) $pack->id] = [
                'label' => ($en ? $pack->name_en : $pack->name_bn).' ('.Display::quantity($item->pack_factor).' '.$item->unitSymbol().')',
                'factor' => $factor,
                'key' => $pack->key,
            ];
        }

        return $options;
    }

    /** Every other unit with a value in force: of the same dimension, and what the item says itself. @return array<string, array{label: string, factor: int, key: string}> */
    private static function others(Item $item, Business $business, ?string $date): array
    {
        return self::together($item, self::general($item, $business, $date), self::said($business, [(string) $item->getKey()], $date)->all());
    }

    /** Units of the same dimension with the value they have for this business, whatever the item; one that has none anywhere is not asked for (batch 46). @return array<string, array{label: string, factor: int, key: string}> */
    private static function general(Item $item, Business $business, ?string $date): array
    {
        $base = $item->baseUnit;
        $options = [];

        foreach ($base ? Unit::query()->where('dimension', $base->dimension)->where('is_base', false)->whereKeyNot($base->id)->whereIn('id', UnitConversion::query()->where('scope', '!=', 'item')->select('from_unit_id'))->orderBy('sort')->get() : [] as $unit) {
            $row = UnitConversion::resolve($unit, $business, null, $date);

            if ($row && (float) $row->factor > 0) {
                $options[(string) $unit->id] = self::option($item, $unit, $row);
            }
        }

        return $options;
    }

    /**
     * What items say themselves (scope "item"), the latest first. Batch 38
     * (M64.01): also in a unit of another kind: a foot of rod kept by the kilo,
     * a kilo of cement kept by the bag, a square foot of tiles.
     *
     * @param  list<string>  $itemIds
     * @return Collection<int, UnitConversion>
     */
    private static function said(Business $business, array $itemIds, ?string $date): Collection
    {
        return UnitConversion::query()->where('scope', 'item')->where('business_id', $business->getKey())->whereIn('item_id', $itemIds)->whereDate('valid_from', '<=', $date ?? now('Asia/Dhaka')->toDateString())
            ->with('fromUnit')->orderByDesc('valid_from')->get();
    }

    /** @param array<string, array{label: string, factor: int, key: string}> $general @param array<int, UnitConversion> $rows @return array<string, array{label: string, factor: int, key: string}> */
    private static function together(Item $item, array $general, array $rows): array
    {
        $rows = collect($rows)->filter(fn (UnitConversion $r) => $r->fromUnit !== null && (string) $r->to_unit_id === (string) $item->base_unit_id)->unique('from_unit_id')->sortBy(fn (UnitConversion $r) => $r->fromUnit->sort);

        foreach ($rows as $row) {
            $general[(string) $row->from_unit_id] = self::option($item, $row->fromUnit, $row);
        }

        // Its own two units are told apart (own()).
        return array_diff_key($general, array_filter([(string) $item->base_unit_id => true, (string) ($item->pack_factor ? $item->pack_unit_id : '') => true]));
    }

    /** @return array{label: string, factor: int, key: string} */
    private static function option(Item $item, Unit $unit, UnitConversion $row): array
    {
        return ['label' => (app()->getLocale() === 'en' ? $unit->name_en : $unit->name_bn).' ('.Display::quantity($row->factor).' '.$item->unitSymbol().')', 'factor' => Num::parse((string) $row->factor, Num::FACTOR), 'key' => $unit->key];
    }

    /**
     * Units and first unit of many items, for a form with all of them: the
     * other units are looked up once for a base unit, not once for an item
     * (batch 37: a shop of clothes has an item for every size and colour), and
     * what items say themselves all at once (batch 38).
     *
     * @param  Collection<int, Item>  $items  with baseUnit and packUnit
     * @return array<string, array{options: array<string, array{label: string, factor: int, key: string}>, units: array<string, string>, unit: ?string}> by item id
     */
    public static function forMany(Collection $items, Business $business): array
    {
        $said = self::said($business, $items->map(fn (Item $i) => (string) $i->getKey())->values()->all(), null)->groupBy('item_id');
        $general = $out = [];

        foreach ($items as $item) {
            $options = self::own($item) + self::together($item, $general[(string) $item->base_unit_id] ??= self::general($item, $business, null), $said->get((string) $item->getKey())?->all() ?? []);
            $out[(string) $item->getKey()] = ['options' => $options, 'units' => array_map(fn (array $o) => $o['label'], $options), 'unit' => self::first($item, $business, $options)];
        }

        return $out;
    }

    /** id => label, for a select. */
    public static function labels(Item $item, Business $business, ?string $date = null): array
    {
        return array_map(fn (array $o) => $o['label'], self::options($item, $business, $date));
    }

    /** Factor (millionths) of one unit for this item, or null when the unit cannot be used for it. */
    public static function factor(Item $item, Business $business, ?string $unitId, ?string $date = null): ?int
    {
        if ($unitId === null || $unitId === '') {
            return null;
        }

        // Its own two units need no look-up (batch 12: online products ask this for every row of a list).
        if ($unitId === (string) $item->base_unit_id) {
            return 1000000;
        }

        if ($unitId === (string) $item->pack_unit_id && $item->pack_factor) {
            return Num::parse((string) $item->pack_factor, Num::FACTOR);
        }

        return self::options($item, $business, $date)[$unitId]['factor'] ?? null;
    }

    /**
     * Batch 38 (M64.01): the last of an item sold in a unit that is no whole
     * number of thousandths (a foot of rod is 0.270662 kg). Each sale rounds by
     * less than a gram; when what is asked is as good as all there is, it is
     * all there is, so goods bought by the foot and sold by the foot end at 0
     * and the last foot is not refused. Within a twentieth of one unit and never
     * more than 20 thousandths. $before: what other lines of the same bill take.
     */
    public static function lastBit(int $qtyBase, int $factor, string $itemId, string $storeId, int $before = 0): int
    {
        if (($crumb = self::crumb($factor)) === 0) {
            return $qtyBase;
        }

        $here = Num::parse((string) (DB::table('stock_balances')->where('item_id', $itemId)->where('stock_location_id', $storeId)->value('qty_base') ?? '0'), Num::QTY) - $before;

        return $here > 0 && abs($here - $qtyBase) <= $crumb ? $here : $qtyBase;
    }

    /** How far rounding may be off with this factor, in thousandths of the base unit; 0 when it never is. */
    public static function crumb(int $factor): int
    {
        return $factor % 1000 === 0 ? 0 : max(1, min(20, intdiv($factor, 20000)));
    }

    /**
     * Batch 46 (M83.03): five tablets of a strip of 14 are typed as 0.357 of
     * it, which is 4.998. What is as near to whole pieces as a part typed with
     * three decimals can come is whole pieces; every other quantity, and what
     * is not kept by the piece, stays as it is.
     */
    public static function wholePieces(int $qtyBase, int $factor, ?Item $item): int
    {
        $whole = intdiv($qtyBase + 500, 1000) * 1000;

        return $whole !== $qtyBase && $whole > 0 && $factor > 1000000 && $factor % 1000000 === 0 && abs($whole - $qtyBase) <= intdiv($factor, 2000000) + 1 && $item?->baseUnit?->key === 'piece' ? $whole : $qtyBase;
    }

    /** The unit the form starts with: মণ for produce (crop_display_unit), else the base unit (BR-M09.01-04). */
    public static function defaultUnit(Item $item, Business $business): ?string
    {
        return self::first($item, $business, self::options($item, $business));
    }

    /** @param array<string, array{label: string, factor: int, key: string}> $options */
    private static function first(Item $item, Business $business, array $options): ?string
    {
        if (StockAccounts::kindOf($item) === 'produce') {
            $key = StockSettings::cropDisplayUnit($business);

            foreach ($options as $id => $o) {
                if ($o['key'] === $key) {
                    return $id;
                }
            }
        }

        return $item->base_unit_id ? (string) $item->base_unit_id : array_key_first($options);
    }
}
