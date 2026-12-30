<?php

namespace App\Modules\ClothGoods\Support;

use App\Models\Business;
use App\Modules\ClothGoods\Models\ClothGood;
use App\Modules\ClothGoods\Models\ClothVariant;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\StockQty;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** M62.01 The goods of a clothing shop and the grid of one, read from the items. Added by hand (batch 37). */
final class ClothList
{
    public const STATES = ['low', 'unused'];

    /** $f: q (name, kind, brand, or the code of an item), state. @param array{q: string, state: string} $f @return Builder<ClothGood> */
    public static function query(Business $b, array $f): Builder
    {
        $like = '%'.addcslashes(mb_strtolower($f['q']), '%_\\').'%';
        $of = fn (string $where) => fn ($q) => $q->from('cloth_variants as v')->join('items as i', 'i.id', '=', 'v.item_id')->leftJoin('item_costs as c', 'c.item_id', '=', 'i.id')->whereColumn('v.cloth_good_id', 'cloth_goods.id')->whereRaw($where)->selectRaw('1');

        return ClothGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(kind) like ?', [$like])->orWhereRaw('lower(brand) like ?', [$like])
                ->orWhereIn('id', ClothVariant::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('item_id', Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereRaw('lower(code) = ?', [mb_strtolower($f['q'])])->select('id'))->select('cloth_good_id'))))
            ->when($f['state'] === 'low', fn ($q) => $q->whereExists($of("i.status = 'active' and coalesce(c.qty_on_hand, 0) <= coalesce(i.low_stock_qty, 0)")))
            // Without any size in use: apart, so that they are not in the way.
            ->when($f['state'] === 'unused', fn ($q) => $q->whereExists($of('1 = 1'))->whereNotExists($of("i.status = 'active'")))
            ->when($f['state'] !== 'unused', fn ($q) => $q->where(fn ($w) => $w->whereExists($of("i.status = 'active'"))->orWhereNotExists($of('1 = 1'))))
            ->with('unit')->orderByRaw('lower(name)')->orderBy('id');
    }

    /** What the list says of each: sizes in use, pieces left, how many are low or empty, lowest and highest price. In two queries. @param Collection<int, ClothGood> $goods @return array<string, array{n: int, qty: float, low: int, out: int, from: ?float, to: ?float, words: string}> */
    public static function sums(Collection $goods): array
    {
        $rows = $goods->isEmpty() ? collect() : ClothVariant::query()->withoutGlobalScope('business')->whereIn('cloth_good_id', $goods->map(fn (ClothGood $g) => (string) $g->getKey())->all())->with(['item.stockCost'])->orderBy('created_at')->orderBy('id')->get()->filter(fn (ClothVariant $v) => $v->active())->groupBy('cloth_good_id');

        return $goods->mapWithKeys(function (ClothGood $g) use ($rows) {
            $of = $rows[(string) $g->getKey()] ?? collect();
            $prices = $of->map(fn (ClothVariant $v) => $v->item->sell_price)->filter(fn ($p) => $p !== null)->map(floatval(...));
            $sizes = ClothGrid::sorted($of->pluck('size')->filter()->unique()->values()->all());

            return [(string) $g->getKey() => [
                'n' => $of->count(), 'qty' => (float) $of->sum(fn (ClothVariant $v) => $v->item->stockQty()), 'low' => $of->filter(fn (ClothVariant $v) => $v->item->stockState() === 'low')->count(), 'out' => $of->filter(fn (ClothVariant $v) => $v->item->stockState() === 'out')->count(),
                'from' => $prices->min(), 'to' => $prices->max(), 'words' => implode(' · ', array_filter([Display::codes(implode(', ', $sizes)), $of->pluck('colour')->filter()->unique()->implode(', ')])),
            ]];
        })->all();
    }

    /**
     * The grid of one design: a row for each size, a column for each colour,
     * and the variant that stands there or null. Without $all only what is in use.
     *
     * @param  Collection<int, ClothVariant>  $variants
     * @return array{design: string, sizes: list<string>, colours: list<string>, cells: array<string, array<string, ClothVariant>>}
     */
    public static function grid(Collection $variants, string $design, bool $all = false): array
    {
        $of = $variants->filter(fn (ClothVariant $v) => $v->design === $design && ($all || $v->active()));
        $cells = [];

        foreach ($of as $v) {
            $cells['s'.$v->size]['c'.$v->colour] = $v;
        }

        return ['design' => $design, 'sizes' => ClothGrid::sorted($of->pluck('size')->unique()->values()->all()), 'colours' => $of->pluck('colour')->unique()->values()->all(), 'cells' => $cells];
    }

    /** Designs in use, in the order they were made. @param Collection<int, ClothVariant> $variants @return list<string> */
    public static function designs(Collection $variants): array
    {
        return $variants->filter(fn (ClothVariant $v) => $v->active())->pluck('design')->unique()->values()->all();
    }

    /** "১২ পিস" in the unit of the good. */
    public static function qty(ClothGood $good, float $qty): string
    {
        return Display::quantity($qty).' '.(app()->getLocale() === 'en' ? $good->unit?->symbol_en : $good->unit?->symbol_bn);
    }

    /** For the counter and the sale form: goods with their items in use, two taps away. @return list<array{name: string, items: list<array{id: string, words: string, left: string, out: bool}>}> */
    public static function forSale(Business $b, int $most = 300): array
    {
        $rows = ClothVariant::query()->withoutGlobalScope('business')->where('cloth_variants.business_id', $b->getKey())->whereHas('item', fn ($q) => $q->where('status', Item::ACTIVE))->with(['item.baseUnit', 'item.stockCost', 'good'])->orderBy('created_at')->orderBy('id')->limit($most)->get();
        $out = [];

        foreach ($rows->groupBy('cloth_good_id') as $of) {
            $rank = array_flip(ClothGrid::sorted($of->pluck('size')->unique()->values()->all()));
            $out[] = ['name' => (string) $of[0]->good->name, 'items' => $of->sortBy(fn (ClothVariant $v) => $rank[$v->size])->sortBy('colour', SORT_STRING)->sortBy('design', SORT_STRING)->values()->map(fn (ClothVariant $v) => [
                'id' => (string) $v->item_id, 'words' => Display::codes($v->words(), ' · ') ?: (string) $v->good->name, 'left' => StockQty::text($v->item, $v->item->stockQty()), 'out' => $v->item->stockState() === 'out',
            ])->all()];
        }

        usort($out, fn ($a, $z) => strcmp($a['name'], $z['name']));

        return $out;
    }
}
