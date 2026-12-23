<?php

namespace App\Modules\PriceBoard\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Items\Models\Item;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\MarketPrices\Support\PriceNow;
use App\Modules\MarketPrices\Support\PriceUnits;
use App\Modules\Stock\Models\ProduceItem;
use App\Modules\Stock\Support\Costing;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M29.02 The own crop in store beside the price in the markets around:
 * quantity × the middle price told last, and what a kg of the own harvest
 * cost (cost of the crop cycles ÷ their main harvest, as M23.01 counts it).
 * A comparison only; it says nothing about selling. By-products (straw) have
 * no price here. Added by hand (batch 25).
 */
final class HeldCrops
{
    /** At most so many crop cycles behind the cost of one crop. */
    private const CYCLES = 5;

    /**
     * @return array{rows: list<array{item: Item, qty: int, text_unit: string, subject: ?PriceSubject, unit: string, now: ?PriceNow, worth: ?int, cost: ?int}>, worth: int, unpriced: int}
     *                                                                                                                                                                                     qty in thousandths of the base unit, worth in paisa, cost in milli (PriceUnits)
     */
    public static function of(Business $business, Place $place, ?string $weight, bool $costs): array
    {
        $produce = ProduceItem::withoutGlobalScope('business')->with('crop')->where('produce_items.business_id', $business->getKey())->whereNotNull('crop_id')
            ->join('item_costs as c', 'c.item_id', '=', 'produce_items.item_id')->where('c.qty_on_hand', '>', 0)
            ->get(['produce_items.*', 'c.qty_on_hand']);
        $items = Item::withoutGlobalScope('business')->whereIn('id', $produce->pluck('item_id'))->get()->keyBy('id');
        $main = Harvest::withoutGlobalScope('business')->posted()->where('business_id', $business->getKey())->whereIn('item_id', $produce->pluck('item_id'))
            ->distinct()->get(['item_id', 'line_role'])->groupBy('item_id');
        $produce = $produce->filter(fn (ProduceItem $p) => isset($items[$p->item_id]) && self::isCrop($p, $items[$p->item_id], $main[$p->item_id] ?? collect()));
        $subjects = PriceBook::subjectsOfCrops($produce->pluck('crop_id')->unique()->values()->all());
        $bases = Unit::query()->whereIn('id', $items->pluck('base_unit_id')->unique())->pluck('key', 'id');
        $found = [];

        foreach ($produce as $p) {
            $found[$p->item_id] = self::subject($subjects, $p, (string) ($bases[$items[$p->item_id]->base_unit_id] ?? ''));
        }

        $nows = PriceBook::nowMany(array_values(array_unique(array_map(fn (PriceSubject $s) => (string) $s->getKey(), array_filter($found)))), $place->districtId, $place->upazilaId);
        $rows = [];

        foreach ($produce as $p) {
            $qty = Num::parse((string) $p->getAttribute('qty_on_hand'), Num::QTY);
            $subject = $found[$p->item_id];
            $now = $subject === null ? null : ($nows[$subject->getKey()] ?? null);
            $rows[] = [
                'item' => $items[$p->item_id], 'qty' => $qty, 'text_unit' => (string) ($bases[$items[$p->item_id]->base_unit_id] ?? ''), 'subject' => $subject,
                'unit' => $subject === null ? 'kg' : Board::unit($subject, $weight), 'now' => $now,
                // Thousandths of a kg × thousandths of a paisa for a kg.
                'worth' => $now === null ? null : Num::mulDiv($qty, $now->middle, 1_000_000),
                'cost' => $costs && $subject !== null && PriceUnits::base($subject->unit) === 'kg' ? self::cost($business, (string) $p->item_id) : null,
            ];
        }

        usort($rows, fn (array $a, array $b) => ($b['worth'] ?? -1) <=> ($a['worth'] ?? -1));

        return ['rows' => $rows, 'worth' => array_sum(array_column($rows, 'worth')), 'unpriced' => count(array_filter($rows, fn (array $r) => $r['worth'] === null))];
    }

    /** Has the business any crop in store? */
    public static function any(Business $business): bool
    {
        return ProduceItem::withoutGlobalScope('business')->where('produce_items.business_id', $business->getKey())->whereNotNull('crop_id')
            ->join('item_costs as c', 'c.item_id', '=', 'produce_items.item_id')->where('c.qty_on_hand', '>', 0)->exists();
    }

    /** Straw has a produce row of its crop too: only what was a main harvest, or carries the crop's own name, is the crop. */
    private static function isCrop(ProduceItem $p, Item $item, Collection $roles): bool
    {
        if ($roles->contains('line_role', Harvest::MAIN)) {
            return true;
        }

        return $roles->isEmpty() && ($p->crop_variety_id !== null || in_array(Item::normalizeName((string) $item->name), array_map(fn ($n) => Item::normalizeName((string) $n), [$p->crop?->name_bn, $p->crop?->name_en]), true));
    }

    /** The thing on the price list that is this item: its variety, else the crop itself; the units must fit. */
    private static function subject(Collection $subjects, ProduceItem $p, string $base): ?PriceSubject
    {
        $of = $subjects->filter(fn (PriceSubject $s) => $s->crop_id === $p->crop_id && PriceUnits::base($s->unit) === $base);

        return ($p->crop_variety_id === null ? null : $of->firstWhere('crop_variety_id', $p->crop_variety_id)) ?? $of->firstWhere('crop_variety_id', null);
    }

    /** What a kg of this crop cost in the harvests of the last months, or null. */
    private static function cost(Business $business, string $itemId): ?int
    {
        $cycles = DB::table('harvests')->where('business_id', $business->getKey())->where('item_id', $itemId)->where('status', Harvest::POSTED)->where('line_role', Harvest::MAIN)
            ->where('harvested_on', '>=', Carbon::now('Asia/Dhaka')->subMonths(BoardSettings::get('cost_months'))->toDateString())
            ->groupBy('operation_id')->orderByRaw('max(harvested_on) desc')->limit(self::CYCLES)->pluck('operation_id');
        $paisa = 0;
        $qty = 0;

        foreach ($cycles as $id) {
            $c = Costing::cycleCost($business, (string) $id);

            // A cycle nobody wrote a cost for would only make the crop look cheap.
            if ($c > 0) {
                $paisa += $c;
                $qty += Costing::harvested((string) $id);
            }
        }

        return $paisa > 0 && $qty > 0 ? Num::mulDiv($paisa, 1_000_000, $qty) : null;
    }
}
