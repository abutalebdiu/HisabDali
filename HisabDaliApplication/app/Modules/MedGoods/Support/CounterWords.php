<?php

namespace App\Modules\MedGoods\Support;

use App\Models\Business;
use App\Modules\MedGoods\Models\MedDetail;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Support\Facades\DB;

/**
 * M83.03 What the counter knows of a medicine beside the item
 * (Pos\Support\PosForms, so the catalogue for selling without internet too):
 * words it is found by, the line under its name, its strip, the unit the line
 * starts in and prices of units of their own. The page does the rest in
 * views/partials/js. Added by hand (batch 46).
 */
final class CounterWords
{
    /**
     * @return array<string, array{unit: string, generic: string, strength: string, find: string, about: string, strip: ?int, unit_keys: array<string, string>, prices?: array<string, int>}> by item id; empty, with no query, for every other business
     */
    public static function forCounter(Business $b): array
    {
        if (! ModuleSwitch::on($b, 'M83')) {
            return [];
        }

        $prices = UnitPrices::own($b);
        $units = array_combine(MedDetail::UNITS, array_map(Medicines::unitId(...), MedDetail::UNITS));
        $forms = (array) __('med_goods.options.form');

        return DB::table('med_details as m')->leftJoin('feed_goods as g', 'g.item_id', '=', 'm.item_id')->leftJoin('parties as p', 'p.id', '=', 'g.company_party_id')->where('m.business_id', $b->getKey())
            ->get(['m.item_id', 'm.brand', 'm.generic', 'm.generic_key', 'm.strength', 'm.strength_key', 'm.form', 'm.shelf', 'm.strip_pieces', 'm.box_count', 'm.sale_unit', DB::raw('coalesce(p.name, g.company_name) as company')])
            ->mapWithKeys(fn ($r) => [(string) $r->item_id => [
                'unit' => $units[$r->sale_unit], 'generic' => (string) $r->generic_key, 'strength' => $r->strength_key.'|'.$r->form,
                'find' => MedWords::plain(implode(' ', [$r->brand, $r->generic, $r->generic_key, $r->strength, $r->company])),
                'about' => implode(' · ', array_filter([$r->generic, $r->strength, $forms[$r->form] ?? null, $r->company, $r->shelf === null ? null : __('med_goods.shelf_is', ['shelf' => $r->shelf])])),
                'strip' => $r->strip_pieces === null ? null : (int) $r->strip_pieces,
                'unit_keys' => array_filter([$units['piece'] => __('med_goods.units.piece'), $units['strip'] => $r->strip_pieces === null ? null : __('med_goods.units.strip'), $units['box'] => $r->box_count === null ? null : __('med_goods.units.box')]),
            ] + (isset($prices[(string) $r->item_id]) ? ['prices' => $prices[(string) $r->item_id]] : [])])->all();
    }
}
