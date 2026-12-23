<?php

namespace App\Modules\ConMaterials\Support;

use App\Models\Business;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Stores;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M45.04 What the forms of materials offer: stores, the goods that are there, units. Reads only. Added by hand (batch 28). */
final class MaterialForms
{
    /** The business's own stores, the main one first: no sites, no goods on the way. @return array<string, string> */
    public static function stores(Business $business): array
    {
        Stores::ensureDefault($business);

        return StockLocation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->noSites()->pickerOrder()->get()->mapWithKeys(fn (StockLocation $s) => [(string) $s->getKey() => $s->label()])->all();
    }

    /** Goods that are in one of these stores, by name. @param list<string> $stores @return list<array{item: Item, there: array<string, int>}> there: store id => thousandths of the base unit */
    public static function inStores(Business $business, array $stores): array
    {
        $there = [];

        foreach (DB::table('stock_balances')->where('business_id', $business->getKey())->whereIn('stock_location_id', $stores)->where('qty_base', '>', 0)->get(['item_id', 'stock_location_id', 'qty_base']) as $b) {
            $there[(string) $b->item_id][(string) $b->stock_location_id] = (int) round((float) $b->qty_base * 1000);
        }

        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey(array_keys($there))->where('track_stock', true)->with(['baseUnit', 'packUnit'])->orderBy('name')->limit((int) ProjectSettings::get('items_max'))->get()
            ->map(fn (Item $i) => ['item' => $i, 'there' => $there[(string) $i->getKey()]])->all();
    }

    /** @return list<array{item: Item, there: array<string, int>}> */
    public static function onSite(Business $business, ConProject $project): array
    {
        return $project->store_id === null ? [] : self::inStores($business, [(string) $project->store_id]);
    }

    /**
     * Units somebody can type for these items: item id => [unit id => name], the bag before the kilo: that is what is counted on a site. Asked of the database once per base unit, not per item.
     *
     * @param  iterable<Item>  $items
     * @return array<string, array<string, string>>
     */
    public static function units(Business $business, iterable $items): array
    {
        $known = [];
        $out = [];

        foreach ($items as $item) {
            $base = (string) $item->base_unit_id;

            if (! isset($known[$base])) {
                $plain = (clone $item)->forceFill(['pack_unit_id' => null, 'pack_factor' => null])->setRelation('packUnit', null);
                $known[$base] = array_map(fn (array $o) => Str::before($o['label'], ' ('), ItemUnits::options($plain, $business));
            }

            $pack = $item->pack_unit_id && $item->pack_factor && $item->packUnit ? [(string) $item->pack_unit_id => app()->getLocale() === 'en' ? $item->packUnit->name_en : $item->packUnit->name_bn] : [];
            $out[(string) $item->getKey()] = $pack + $known[$base];
        }

        return $out;
    }
}
