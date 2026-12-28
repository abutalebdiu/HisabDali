<?php

namespace App\Modules\PriceChanges\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\BuildGoods\Support\BuildUnits;
use App\Modules\Items\Models\Item;
use App\Modules\PriceChanges\Models\PriceChange;
use App\Modules\PriceChanges\Models\PriceChangeLine;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Collection;

/**
 * M64.04 The goods of a company for the form of a price change: of the brand,
 * bought from this supplier, or on an earlier change of theirs; each in the
 * unit its price is told in, with what it cost and what it sells for now.
 * Added by hand (batch 39).
 */
final class ChangeGoods
{
    /**
     * @param  array{party_id?: ?string, brand?: ?string, kind?: ?string, all?: bool}  $of
     * @param  list<string>  $keep  items that are in the list whatever the company
     * @return array{rows: array<string, array<string, mixed>>, known: bool, more: bool} rows by item id
     */
    public static function rows(Business $b, array $of, array $keep = []): array
    {
        $kinds = BuildGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->get(['item_id', 'kind', 'brand'])->keyBy(fn (BuildGood $g) => (string) $g->item_id);
        $mine = ($of['all'] ?? false) ? null : self::ofCompany($b, $of['party_id'] ?? null, $of['brand'] ?? null, $kinds);
        $known = $mine === null || $mine !== [];
        $kind = $of['kind'] ?? null;
        $max = (int) ChangeSettings::get('rows_max');

        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->with(['baseUnit', 'packUnit', 'stockCost'])
            ->when($mine !== null && $mine !== [], fn ($q) => $q->whereIn('id', [...$mine, ...$keep]))->orderBy('name')->get()
            ->filter(fn (Item $i) => blank($kind) || in_array((string) $i->getKey(), $keep, true) || ($kinds->get((string) $i->getKey())?->kind ?? 'none') === $kind)
            ->sortBy(fn (Item $i) => (in_array((string) $i->getKey(), $keep, true) ? 0 : 1000) + (int) array_search($kinds->get((string) $i->getKey())?->kind ?? 'other', BuildGood::KINDS, true))->values();

        return ['rows' => self::of($b, $items->take($max), $kinds->map(fn (BuildGood $g) => $g->kind)->all()), 'known' => $known, 'more' => $items->count() > $max];
    }

    /**
     * Each with its unit and its prices now, in paisa for that unit.
     *
     * @param  Collection<int, Item>  $items
     * @param  array<string, string>  $kinds
     * @return array<string, array{item: Item, name: string, kind: ?string, unit_id: string, unit: string, factor: int, have: string, old_buy: ?int, old_sell: ?int}>
     */
    public static function of(Business $b, Collection $items, array $kinds): array
    {
        $ids = $items->map(fn (Item $i) => (string) $i->getKey())->all();
        $units = ItemUnits::forMany($items, $b);
        [$ask, $buys, $bought] = [PriceNow::asker($b, $ids), PriceNow::lines($b, $ids, 'buy'), self::lastBought($b, $ids)];
        $out = [];

        foreach ($items as $item) {
            $id = (string) $item->getKey();
            $options = $units[$id]['options'];
            $base = (string) $item->baseUnit?->key;
            $kind = $kinds[$id] ?? null;
            $key = $kind === null ? $base : BuildUnits::priceUnit($kind, $base, array_column($options, 'key'));
            $unitId = (string) (array_key_first(array_filter($options, fn (array $o) => $o['key'] === $key)) ?? $item->base_unit_id);
            $factor = $options[$unitId]['factor'] ?? 1000000;
            $out[$id] = ['item' => $item, 'name' => $item->name, 'kind' => $kind, 'unit_id' => $unitId, 'unit' => BuildUnits::word($key), 'factor' => $factor, 'have' => $item->track_stock ? BuildUnits::spoken($item, $item->stockQty()) : '',
                'old_buy' => self::buyBefore($item, $factor, $buys->get($id), $bought->get($id)), 'old_sell' => $ask($item, $unitId, $options)];
        }

        return $out;
    }

    /** Brands of the goods of the shop and of earlier changes, for the list to choose from. @return list<string> */
    public static function brands(Business $b): array
    {
        return BuildGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereNotNull('brand')->distinct()->pluck('brand')
            ->merge(PriceChange::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereNotNull('brand')->distinct()->pluck('brand'))->map(fn ($s) => trim((string) $s))->filter()->unique(fn ($s) => mb_strtolower($s))->sort()->values()->all();
    }

    // ------------------------------------------------------------------ steps

    /** @param Collection<string, BuildGood> $kinds @return list<string> */
    private static function ofCompany(Business $b, ?string $partyId, ?string $brand, Collection $kinds): array
    {
        $ids = [];
        $brand = mb_strtolower(trim((string) $brand));

        if ($brand !== '') {
            $ids = $kinds->filter(fn (BuildGood $g) => mb_strtolower(trim((string) $g->brand)) === $brand)->keys()->all();
        }

        $before = PriceChangeLine::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('price_change_id', PriceChange::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())
            ->where(fn ($q) => $q->whereRaw('false')->when($brand !== '', fn ($w) => $w->orWhereRaw('lower(brand) = ?', [$brand]))->when(filled($partyId), fn ($w) => $w->orWhere('party_id', $partyId)))->select('id'))->distinct()->pluck('item_id')->all();
        $bought = blank($partyId) ? [] : VoucherLine::query()->withoutGlobalScope('business')->whereIn('voucher_id', Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'purchase')->where('status', Voucher::POSTED)->where('party_id', $partyId)->select('id'))
            ->where('line_kind', VoucherLine::ITEM)->whereNotNull('item_id')->distinct()->pluck('item_id')->all();

        return array_values(array_unique(array_map(strval(...), [...$ids, ...$before, ...$bought])));
    }

    /** The newest posted purchase of each: price in paisa, factor of its unit, day. @param list<string> $ids @return Collection<string, object> */
    private static function lastBought(Business $b, array $ids): Collection
    {
        return VoucherLine::query()->withoutGlobalScope('business')->toBase()->join('vouchers as v', 'v.id', '=', 'voucher_lines.voucher_id')->where('v.business_id', $b->getKey())->where('v.voucher_type', 'purchase')->where('v.status', Voucher::POSTED)
            ->where('voucher_lines.line_kind', VoucherLine::ITEM)->whereIn('voucher_lines.item_id', $ids)->where('voucher_lines.rate_paisa', '>', 0)->where('voucher_lines.factor', '>', 0)
            ->selectRaw('distinct on (voucher_lines.item_id) voucher_lines.item_id, voucher_lines.rate_paisa, voucher_lines.factor, v.voucher_date as day')->orderBy('voucher_lines.item_id')->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')
            ->get()->keyBy(fn (object $r) => (string) $r->item_id);
    }

    /** What he paid last or was told last, whichever is newer; else the buying price of the item. */
    private static function buyBefore(Item $item, int $factor, ?PriceChangeLine $told, ?object $bought): ?int
    {
        if ($bought !== null && ($told === null || substr((string) $bought->day, 0, 10) > (string) $told->getAttribute('from_day'))) {
            return Num::mulDiv((int) $bought->rate_paisa, $factor, Num::parse((string) $bought->factor, Num::FACTOR));
        }

        return $told !== null ? Num::mulDiv((int) $told->new_buy_paisa, $factor, $told->factorSteps()) : PriceNow::buy($item, $factor, null);
    }
}
