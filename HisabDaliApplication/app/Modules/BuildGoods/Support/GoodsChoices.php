<?php

namespace App\Modules\BuildGoods\Support;

use App\Models\Business;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\Items\Models\Item;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use Illuminate\Support\Str;

/**
 * M64 Goods to choose in the forms for a site: each with each of its units as
 * "item:unit", with the usual price of one. Building materials come first.
 * Added by hand (batch 38).
 */
final class GoodsChoices
{
    /** @return array<string, array{name: string, kind: string, have: ?string, factor: int, sell: string, buy: string}> have: on hand in this unit; prices in taka, "" when the item has none */
    public static function all(Business $b): array
    {
        $kinds = BuildGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->pluck('kind', 'item_id');
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->with(['baseUnit', 'packUnit', 'stockCost'])->orderBy('name')->limit((int) BuildSettings::get('choices_max'))->get()
            ->sortBy(fn (Item $i) => $kinds->has((string) $i->getKey()) ? array_search($kinds[(string) $i->getKey()], BuildGood::KINDS, true) : 99)->values();
        $units = ItemUnits::forMany($items, $b);
        // Batch 39 (M64.04): a ton costs what was typed for a ton while that price stands.
        $ids = $items->map(fn (Item $i) => (string) $i->getKey())->all();
        [$sells, $buys] = [PriceNow::lines($b, $ids), PriceNow::lines($b, $ids, 'buy')];
        $out = [];

        foreach ($items as $item) {
            $id = (string) $item->getKey();
            $all = BuildUnits::keep($item, $units[(string) $item->getKey()]['options']);
            // The unit people say first: ton, bag, thousand.
            uasort($all, fn (array $x, array $y) => $y['factor'] <=> $x['factor']);

            foreach ($all as $unitId => $u) {
                $out[$id.':'.$unitId] = ['name' => $item->name.', '.BuildUnits::word($u['key']), 'kind' => $kinds->get($id, 'none'), 'have' => $item->track_stock ? Num::format(Num::mulDiv(Num::parse(number_format($item->stockQty(), 3, '.', ''), Num::QTY), 1000000, $u['factor']), 3) : null, 'factor' => $u['factor'], 'sell' => self::taka(PriceNow::sell($item, $u['factor'], $sells->get($id))), 'buy' => self::taka(PriceNow::buy($item, $u['factor'], $buys->get($id)))];
            }
        }

        return $out;
    }

    /**
     * What the form sent, as the sale and the purchase take it. $lines: what,
     * qty, rate and buy (taka; empty: the usual price).
     *
     * @param  array<int|string, array<string, mixed>>  $lines
     * @return list<array{item: Item, item_id: string, unit_id: string, qty: string, rate: string, buy: string}>
     *
     * @throws BuildException lines, goods, price
     */
    public static function lines(Business $b, array $lines, bool $buying = false): array
    {
        $out = [];
        $ids = array_values(array_filter(array_map(fn (array $l) => explode(':', (string) ($l['what'] ?? ''), 2)[0], $lines), Str::isUuid(...)));
        [$sells, $buys] = [PriceNow::lines($b, $ids), PriceNow::lines($b, $ids, 'buy')];

        foreach ($lines as $i => $line) {
            [$itemId, $unitId] = array_pad(explode(':', (string) ($line['what'] ?? ''), 2), 2, '');
            $item = Str::isUuid($itemId) ? Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->with(['baseUnit', 'packUnit'])->find($itemId) : null;
            $factor = $item === null ? null : ItemUnits::factor($item, $b, $unitId);
            $factor === null && throw new BuildException('goods', [], 'lines.'.$i.'.what');
            $rate = filled($line['rate'] ?? null) ? (string) $line['rate'] : self::taka(PriceNow::sell($item, $factor, $sells->get($itemId)));
            $buy = filled($line['buy'] ?? null) ? (string) $line['buy'] : self::taka(PriceNow::buy($item, $factor, $buys->get($itemId)));
            $rate === '' && throw new BuildException('price', ['name' => $item->name], 'lines.'.$i.'.rate');
            $buying && $buy === '' && throw new BuildException('buy', ['name' => $item->name], 'lines.'.$i.'.buy');
            $out[] = ['item' => $item, 'item_id' => $itemId, 'unit_id' => $unitId, 'qty' => (string) $line['qty'], 'rate' => $rate, 'buy' => $buy];
        }

        return $out === [] ? throw new BuildException('lines', [], 'lines') : $out;
    }

    private static function taka(?int $paisa): string
    {
        return $paisa === null || $paisa <= 0 ? '' : Num::taka($paisa);
    }
}
