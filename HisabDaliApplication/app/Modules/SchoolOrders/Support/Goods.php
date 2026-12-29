<?php

namespace App\Modules\SchoolOrders\Support;

use App\Models\Business;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\PriceLists\Support\PriceBook;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M66.03 The goods of the shop as lists and orders of schools need them: by a
 * name that can be typed or picked, always in the smallest unit of the good (a
 * piece), with today's price, what is in the shop, and publisher and class
 * where BookGoods (M66.01) knows them. Added by hand (batch 39).
 */
final class Goods
{
    /**
     * Name to pick => item id. The year of a book stands beside its name; two goods that still have one name carry their code.
     *
     * @return array<string, string>
     */
    public static function names(Business $b): array
    {
        $items = self::query($b)->where('status', Item::ACTIVE)->orderBy('name')->limit((int) SchoolSettings::get('goods_max'))->get(['id', 'name', 'code']);
        $years = self::books($b)->pluck('year', 'item_id');
        $label = fn (Item $i) => self::label((string) $i->name, $years[(string) $i->getKey()] ?? null);
        $twice = $items->countBy($label);
        $out = [];

        foreach ($items as $item) {
            $name = $label($item);
            $out[$twice[$name] > 1 ? $name.' ['.$item->code.']' : $name] = (string) $item->getKey();
        }

        return $out;
    }

    public static function label(string $name, mixed $year): string
    {
        return $year === null || $year === '' || str_contains($name, (string) $year) ? $name : $name.' ('.$year.')';
    }

    /** The item id of what was typed or picked, or null. @param array<string, string> $names of names() */
    public static function match(array $names, string $typed): ?string
    {
        $typed = trim($typed);

        if (isset($names[$typed])) {
            return $names[$typed];
        }

        $same = array_unique(array_filter($names, fn (string $id, string $name) => mb_strtolower($name) === mb_strtolower($typed), ARRAY_FILTER_USE_BOTH));

        return count($same) === 1 ? reset($same) : null;
    }

    /** @param list<string> $ids @return Collection<string, Item> by id, with the base unit */
    public static function items(Business $b, array $ids): Collection
    {
        return self::query($b)->whereIn('id', array_values(array_unique(array_filter($ids, Str::isUuid(...)))))->with('baseUnit')->get()->keyBy(fn (Item $i) => (string) $i->getKey());
    }

    /**
     * Today's price of one piece: the customer's price list, the shop's, or the price of the item.
     *
     * @param Collection<string, Item> $items
     * @return array<string, ?int> paisa by item id, null when there is none
     */
    public static function rates(Business $b, Collection $items, ?string $partyId, ?string $day = null): array
    {
        $day ??= SchoolSettings::today();
        $lists = PriceBook::candidates($b, $partyId, $day) !== [];
        $out = [];

        foreach ($items as $id => $item) {
            $found = $lists ? PriceBook::rate($b, $id, (string) $item->base_unit_id, $partyId, $day) : null;
            $out[$id] = $found !== null ? (int) $found['rate_paisa'] : ($item->sell_price === null || (float) $item->sell_price <= 0 ? null : Num::parse((string) $item->sell_price, 2));
        }

        return $out;
    }

    public static function taka(?int $paisa): string
    {
        return $paisa === null ? '' : (string) preg_replace('/\.00$/', '', Money::toTaka($paisa));
    }

    /** What is in the shop, in thousandths. @param list<string> $ids @return array<string, int> */
    public static function onHand(Business $b, array $ids): array
    {
        return $ids === [] ? [] : DB::table('stock_balances')->where('business_id', $b->getKey())->whereIn('item_id', array_values(array_unique($ids)))->groupBy('item_id')->selectRaw('item_id, sum(qty_base) as n')->pluck('n', 'item_id')->map(fn ($n) => Num::parse((string) $n, Num::QTY))->all();
    }

    public static function store(Business $b): string
    {
        return (string) Stores::ensureDefault($b)->getKey();
    }

    /**
     * Publisher, class and year of goods, where the shop wrote them (M66.01).
     *
     * @param list<string>|null $ids
     * @return Collection<string, object> by item id
     */
    public static function books(Business $b, ?array $ids = null): Collection
    {
        if (! class_exists(BookGood::class) || ! Schema::hasColumn('book_goods', 'item_id')) {
            return collect();
        }

        return DB::table('book_goods')->where('business_id', $b->getKey())->when($ids !== null, fn ($q) => $q->whereIn('item_id', array_values(array_unique($ids))))->get(['item_id', 'publisher', 'class_key', 'year'])->keyBy(fn ($r) => (string) $r->item_id);
    }

    private static function query(Business $b)
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('item_type', '!=', 'service');
    }
}
