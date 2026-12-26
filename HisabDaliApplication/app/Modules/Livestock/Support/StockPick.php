<?php

namespace App\Modules\Livestock\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Stock\Support\StockQty;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M30.02 What of the own stock can be fed or used: only what is there, for those who may see items. Added by hand (batch 25). */
final class StockPick
{
    public static function on(Business $business): bool
    {
        return Access::allows('core.inventory.item.view') && ModuleSwitch::on($business, 'M09');
    }

    /**
     * May this person see what a record cost? On a poultry or dairy farm
     * (batch 35) only with the right to see cost and profit: a helper who
     * writes the day sees no sums. With M30 it stays as it was.
     */
    public static function seesCost(): bool
    {
        $business = CurrentBusiness::get();

        return Access::allows('agri.livestock.profit.view') || ($business !== null && ModuleSwitch::on($business, 'M30'));
    }

    /** @return array<string, string> item => "ভুসি (আছে ৮৭ কেজি)" */
    public static function items(Business $business): array
    {
        if (! self::on($business)) {
            return [];
        }

        $held = DB::table('stock_balances')->where('business_id', $business->getKey())->groupBy('item_id')->havingRaw('sum(qty_base) > 0')->selectRaw('item_id, sum(qty_base) as qty')->pluck('qty', 'item_id');

        return Item::query()->with(['baseUnit', 'packUnit'])->whereIn('id', $held->keys())->where('track_stock', true)->where('item_type', '!=', 'service')->where('status', Item::ACTIVE)->orderBy('name')->limit((int) LivestockSettings::get('items_max'))->get()
            ->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => (string) __('livestock.item_held', ['item' => $i->name, 'qty' => StockQty::text($i, $held[$i->getKey()], $business)])])->all();
    }

    /** How the base unit of an item is kept on a record: one of lang livestock.units, else its own sign. */
    public static function unitOf(?string $itemId): ?string
    {
        $unit = Item::query()->withoutGlobalScope('business')->with('baseUnit')->find($itemId)?->baseUnit;

        if ($unit === null) {
            return null;
        }

        $key = $unit->key === 'pcs' ? 'piece' : (string) $unit->key;

        return array_key_exists($key, (array) __('livestock.units', [], 'bn')) ? $key : mb_substr((string) $unit->symbol_bn, 0, 20);
    }

    /** "১২.৫ কেজি" of a record. */
    public static function amount(float|int|null $qty, ?string $unit): string
    {
        $words = (array) __('livestock.units');

        return trim(Display::quantity($qty).' '.($words[$unit] ?? $unit ?? ''));
    }
}
