<?php

namespace App\Modules\MedGoods\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Facades\DB;

/**
 * M83.03 A price of a strip or a box of its own. An item (M09) has one price,
 * by the piece in whole paisa; a strip of 14 for 25 taka is not 14 times such
 * a price. So the price of a strip or box that does not follow from the piece
 * is kept in med_details, and the counter, the bills without internet and the
 * sale form ask for it here before they multiply. A price list (M12.06) still
 * goes before both.
 *
 * It holds only while the price of a piece on the item is the one it was set
 * with (piece_paisa): when somebody changes the item's price on another page,
 * strip and box follow the new price again until they are typed anew.
 *
 * Added by hand (batch 46).
 */
final class UnitPrices
{
    /**
     * Paisa of one of each unit out of what was typed; the others follow the
     * one typed: a piece out of a strip is rounded to the nearest paisa (half
     * up), a box out of a strip is exact, out of its strips where both strip
     * and piece were typed.
     *
     * @param  array<string, ?int>  $typed  paisa by unit key
     * @param  array<string, int>  $pieces  pieces by unit key, the units it has
     * @return array<string, int> by unit key; empty when nothing was typed
     */
    public static function work(array $typed, array $pieces): array
    {
        $typed = array_filter(array_intersect_key($typed, $pieces), fn (?int $p) => $p !== null && $p > 0);

        if ($typed === []) {
            return [];
        }

        $out = [];

        foreach ($pieces as $unit => $n) {
            // Out of the largest unit in it that was typed (a box is never dearer than its strips), else out of the smallest typed.
            $in = array_keys(array_intersect_key(array_filter($pieces, fn (int $size) => $size <= $n), $typed));
            $from = isset($typed[$unit]) ? $unit : (string) (end($in) ?: array_key_first(array_intersect_key($pieces, $typed)));
            $out[$unit] = max(1, Num::mulDiv($typed[$from], $n, $pieces[$from]));
        }

        return $out;
    }

    /** Price of one unit of a medicine now, in paisa; null when the item has no price. */
    public static function of(MedDetail $med, string $unit): ?int
    {
        $n = $med->pieces($unit);
        $sell = $med->item?->sell_price;

        if ($n === null || $sell === null) {
            return null;
        }

        $piece = Num::parse((string) $sell, 2);

        return ($piece === $med->piece_paisa && $unit !== 'piece' ? $med->getAttribute($unit.'_paisa') : null) ?? $piece * $n;
    }

    /** What stands in the fields of the form: only what was typed, the rest follows. @return array<string, ?int> */
    public static function typed(MedDetail $med): array
    {
        $piece = $med->item?->sell_price === null ? null : Num::parse((string) $med->item->sell_price, 2);
        $keep = $piece !== null && $piece === $med->piece_paisa ? array_filter(explode(',', (string) $med->price_typed)) : ['piece'];
        $out = [];

        foreach (MedDetail::UNITS as $unit) {
            $out[$unit] = in_array($unit, $keep, true) ? self::of($med, $unit) : null;
        }

        return $out;
    }

    /**
     * Prices of units of their own, for the pages that sell: item id => unit
     * id => paisa. Empty, with no query, for a business without M83.
     *
     * @param  list<string>|null  $itemIds  null: all of the shop
     * @return array<string, array<string, int>>
     */
    public static function own(Business $business, ?array $itemIds = null): array
    {
        if ($itemIds === [] || ! ModuleSwitch::on($business, 'M83')) {
            return [];
        }

        $rows = DB::table('med_details')->join('items', 'items.id', '=', 'med_details.item_id')->where('med_details.business_id', $business->getKey())->when($itemIds !== null, fn ($q) => $q->whereIn('med_details.item_id', $itemIds))
            ->whereRaw('round(items.sell_price * 100) = med_details.piece_paisa')->where(fn ($q) => $q->whereNotNull('med_details.strip_paisa')->orWhereNotNull('med_details.box_paisa'))
            ->get(['med_details.item_id', 'med_details.strip_paisa', 'med_details.box_paisa']);

        if ($rows->isEmpty()) {
            return [];
        }

        $units = Unit::query()->whereIn('key', ['strip', 'box'])->pluck('id', 'key');

        return $rows->mapWithKeys(fn ($r) => [(string) $r->item_id => array_filter([(string) $units['strip'] => (int) $r->strip_paisa, (string) $units['box'] => (int) $r->box_paisa])])->all();
    }
}
