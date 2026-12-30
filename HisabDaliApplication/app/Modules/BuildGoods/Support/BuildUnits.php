<?php

namespace App\Modules\BuildGoods\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M64.01 How much a ton, a bag, a thousand, a foot, a bar, a box or a square
 * foot of one item is, out of its figures, and the only place that writes
 * these as factors of the item: its larger unit (pack) and rows of
 * unit_conversions with scope "item". Purchase, sale, counter and stock then
 * use them like any other factor. Added by hand (batch 38).
 */
final class BuildUnits
{
    /** Units an item of a kind can be kept in, the usual one first. */
    public const BASES = [
        'rod' => ['kg'], 'cement' => ['bag', 'kg'], 'brick' => ['piece'], 'sand' => ['cft'], 'stone' => ['cft'], 'tile' => ['piece'],
        'tin' => ['piece', 'foot'], 'pipe' => ['piece', 'foot'], 'wood' => ['cft', 'piece', 'foot'], 'paint' => ['piece', 'litre'], 'other' => ['piece', 'kg', 'foot', 'cft', 'litre'],
    ];

    /** The larger unit people speak in, when it is known. */
    private const PACK = ['rod' => ['ton'], 'brick' => ['thousand'], 'tile' => ['box'], 'tin' => ['bundle', 'box'], 'pipe' => ['bundle', 'box'], 'wood' => ['bundle'], 'paint' => ['box'], 'other' => ['box', 'bundle'], 'cement' => ['bag']];

    /** The unit in which a price is usually told. */
    private const PRICE = ['rod' => 'ton', 'cement' => 'bag', 'brick' => 'thousand'];

    /**
     * Units of an item with what one is in a common measure of the kind.
     *
     * @param  array<string, mixed>  $f  figures (BuildGood::FIGURES)
     * @return array<string, float> unit key => measure
     */
    public static function measures(string $kind, string $base, array $f): array
    {
        $n = fn (string $key) => filled($f[$key] ?? null) ? (float) $f[$key] : 0.0;
        $piece = fn (float $of) => array_filter(['box' => $n('pieces_box') * $of, 'bundle' => $n('pieces_bundle') * $of]);
        $out = [];

        if ($kind === 'rod') {
            $foot = $n('kg_metre') * (float) BuildSettings::get('metre_of_foot');
            $bar = $foot * $n('feet_piece');
            $out = ['kg' => 1.0, 'ton' => 1000.0] + array_filter(['foot' => $foot, 'piece' => $bar]) + ($bar > 0 ? array_filter(['bundle' => $bar * $n('pieces_bundle')]) : []);
        } elseif ($kind === 'cement') {
            $out = ['kg' => 1.0, 'ton' => 1000.0] + array_filter(['bag' => $n('kg_bag')]);
        } elseif ($kind === 'brick') {
            $out = ['piece' => 1.0, 'thousand' => 1000.0];
        } elseif (! in_array($kind, ['sand', 'stone'], true)) {
            $out = ['piece' => 1.0] + array_filter(['foot' => $n('feet_piece') > 0 ? 1 / $n('feet_piece') : 0.0, 'sqft' => $n('sqft_piece') > 0 ? 1 / $n('sqft_piece') : 0.0]) + $piece(1.0);
        }

        // Kept in something the figures say nothing about: only that unit.
        return isset($out[$base]) ? $out : [$base => 1.0];
    }

    /** Factor of each unit but the base one to the base, as text with 6 decimals. @param array<string, mixed> $f @return array<string, string> */
    public static function factors(string $kind, string $base, array $f): array
    {
        $all = self::measures($kind, $base, $f);
        $out = [];

        foreach ($all as $key => $measure) {
            $factor = number_format(round($measure / $all[$base], 6), 6, '.', '');

            if ($key !== $base && (float) $factor > 0) {
                $out[$key] = $factor;
            }
        }

        return $out;
    }

    /** The larger unit a new item gets. @param array<string, string> $factors */
    public static function pack(string $kind, string $base, array $factors): ?string
    {
        foreach (self::PACK[$kind] ?? [] as $key) {
            if ($key !== $base && isset($factors[$key]) && (float) $factors[$key] >= 1) {
                return $key;
            }
        }

        return null;
    }

    /** The unit the price of this kind is told in, among those the item has. @param list<string> $has */
    public static function priceUnit(string $kind, string $base, array $has): string
    {
        $usual = self::PRICE[$kind] ?? $base;

        return in_array($usual, $has, true) ? $usual : $base;
    }

    /**
     * Put the factors of the figures on the item. A new value holds from
     * today; what is written already keeps its own (voucher_lines.factor).
     *
     * @throws BuildException base
     */
    public static function write(Business $b, Item $item, BuildGood $good, ?string $userId): void
    {
        $item->loadMissing(['baseUnit', 'packUnit']);
        $base = (string) $item->baseUnit?->key;
        in_array($base, self::BASES[$good->kind], true) || throw new BuildException('base', ['name' => $item->name, 'units' => self::names(self::BASES[$good->kind])], 'item_id');
        $factors = self::factors($good->kind, $base, $good->only(BuildGood::FIGURES));
        $units = Unit::query()->whereIn('key', array_keys($factors))->get()->keyBy('key');
        $pack = $item->pack_unit_id ? (string) $item->packUnit?->key : self::pack($good->kind, $base, $factors);

        foreach ($factors as $key => $factor) {
            $unit = $units->get($key);

            if ($unit === null) {
                continue;
            }
            if ($key === $pack) {
                $item->forceFill(['pack_unit_id' => $unit->getKey(), 'pack_factor' => $factor]);
                $item->save();
                $item->unsetRelation('packUnit');

                continue;
            }

            self::conversion($b, $item, $unit, $factor, $userId);
        }
    }

    /**
     * How much of an item in the words of the shop: whole tons, thousands or
     * boxes, then the rest ("৩ টন ২০০ কেজি").
     */
    public static function spoken(Item $item, mixed $qtyBase): string
    {
        $milli = Num::parse($qtyBase === null ? '0' : (string) $qtyBase, Num::QTY);
        $pack = $item->pack_unit_id && $item->pack_factor ? intdiv(Num::parse((string) $item->pack_factor, Num::FACTOR), 1000) : 0;

        if ($pack <= 1000 || abs($milli) < $pack) {
            return $pack > 1000 || ! $item->pack_unit_id ? self::plain($item, $milli) : StockQty::text($item, Num::format($milli, 3));
        }

        $rest = abs($milli) % $pack;

        return ($milli < 0 ? '−' : '').Display::quantity(intdiv(abs($milli), $pack)).' '.self::name($item->packUnit).($rest > 0 ? ' '.self::plain($item, $rest) : '');
    }

    /** What a quantity is in every unit of the item. @return array<string, array{key: string, name: string, factor: int, qty: string}> by unit id */
    public static function everywhere(Business $b, Item $item, int $milliBase): array
    {
        return array_map(fn (array $o) => ['key' => $o['key'], 'name' => self::word($o['key']), 'factor' => $o['factor'], 'qty' => Num::format(Num::mulDiv($milliBase, 1000000, $o['factor']), 3)], self::spokenUnits($b, $item));
    }

    /** Units of the item without those nobody uses for such goods (dozens of bricks, maunds of rod). @return array<string, array{label: string, factor: int, key: string}> */
    public static function spokenUnits(Business $b, Item $item): array
    {
        return self::keep($item, ItemUnits::options($item, $b));
    }

    /** @param array<string, array{label: string, factor: int, key: string}> $options @return array<string, array{label: string, factor: int, key: string}> */
    public static function keep(Item $item, array $options): array
    {
        $said = ['kg', 'ton', 'bag', 'piece', 'thousand', 'foot', 'bundle', 'box', 'sqft', 'cft', 'litre'];

        return array_filter($options, fn (array $o, string $id) => in_array($o['key'], $said, true) || $id === (string) $item->base_unit_id || $id === (string) $item->pack_unit_id, ARRAY_FILTER_USE_BOTH);
    }

    /** Name of a unit in the language of the page. */
    public static function word(string $key): string
    {
        static $names = [];
        $names[$key] ??= Unit::query()->where('key', $key)->first(['name_bn', 'name_en']);

        return (string) (app()->getLocale() === 'en' ? $names[$key]?->name_en : $names[$key]?->name_bn);
    }

    /** @param list<string> $keys */
    public static function names(array $keys): string
    {
        return implode(', ', array_map(self::word(...), $keys));
    }

    // ------------------------------------------------------------------ steps

    private static function plain(Item $item, int $milli): string
    {
        return ($milli < 0 ? '−' : '').Display::quantity(Num::format(abs($milli), 3)).' '.self::name($item->baseUnit);
    }

    private static function name(?Unit $unit): string
    {
        return (string) (app()->getLocale() === 'en' ? $unit?->name_en : $unit?->name_bn);
    }

    /** One unit as a factor of this item; also for the box of a medicine (MedGoods, batch 46). */
    public static function conversion(Business $b, Item $item, Unit $unit, string $factor, ?string $userId): void
    {
        $same = fn (?UnitConversion $row) => $row !== null && Num::parse((string) $row->factor, Num::FACTOR) === Num::parse($factor, Num::FACTOR);
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $last = UnitConversion::query()->where('scope', 'item')->where('business_id', $b->getKey())->where('item_id', $item->getKey())->where('from_unit_id', $unit->getKey())->orderByDesc('valid_from')->first();

        // Said for the whole country already (a ton, a thousand), or as it was.
        if ($same($last) || ($last === null && $unit->dimension === $item->baseUnit->dimension && $same(UnitConversion::resolve($unit, $b)))) {
            return;
        }
        if ($last !== null && $last->valid_from->toDateString() >= $today) {
            $last->forceFill(['factor' => $factor, 'created_by' => $userId])->save(); // put right on the day it was written

            return;
        }

        (new UnitConversion)->forceFill(['from_unit_id' => $unit->getKey(), 'to_unit_id' => $item->base_unit_id, 'factor' => $factor, 'scope' => 'item', 'business_id' => $b->getKey(), 'item_id' => $item->getKey(),
            'valid_from' => $last === null ? '2000-01-01' : $today, 'created_by' => $userId])->save();
    }
}
