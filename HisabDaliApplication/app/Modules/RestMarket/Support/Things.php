<?php

namespace App\Modules\RestMarket\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\BanglaInput;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M82.04 What is bought at the market and kept in the stock: every item with
 * stock, so raw material and bottles alike (a dish that is cooked has none).
 * How much is typed the way it is said: "12.5", "৫০০ গ্রাম", "৩০ পিস"; a unit
 * written behind the number counts more than the one that is picked. Added by
 * hand (batch 46).
 */
final class Things
{
    /** Other ways to write a unit. */
    private const SAID = ['kg' => ['kgs', 'কিলো', 'কেজী'], 'gram' => ['gm', 'gms', 'grams'], 'litre' => ['ltr', 'liter', 'litres'], 'piece' => ['pcs', 'pieces', 'টা', 'টি', 'পিছ'], 'ml' => ['মিলিলিটার']];

    /** @return Collection<int, Item> by name */
    public static function all(Business $b): Collection
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('item_type', '!=', 'service')
            ->with(['baseUnit', 'packUnit', 'stockCost'])->orderByRaw('lower(name)')->orderBy('id')->get();
    }

    /** Units of the form: the common ones, and what a thing is packed in. @param Collection<int, Item> $things @return Collection<int, Unit> */
    public static function units(Collection $things): Collection
    {
        $common = (array) MarketSettings::get('units');

        return Unit::query()->whereIn('key', $common)->orWhereIn('id', $things->pluck('pack_unit_id')->filter()->unique()->values()->all())->orderBy('sort')->get()
            ->sortBy(fn (Unit $u) => ($i = array_search($u->key, $common, true)) === false ? 100 : $i)->values();
    }

    /** @return array{0: string, 1: ?string}|null quantity and the id of the unit that was written; null when it is no quantity */
    public static function read(string $typed, Collection $units): ?array
    {
        $typed = (string) BanglaInput::number((string) BanglaInput::text($typed));

        if (preg_match('/^(\d{1,9}(?:\.\d{1,3})?)(\D*)$/u', $typed, $m) !== 1 || Num::parse($m[1], Num::QTY) <= 0) {
            return null;
        }

        $word = self::plain($m[2]);

        if ($word === '') {
            return [$m[1], null];
        }

        foreach ($units as $u) {
            if (in_array($word, array_map(self::plain(...), [$u->key, $u->name_bn, $u->name_en, $u->symbol_bn, $u->symbol_en, ...(self::SAID[$u->key] ?? [])]), true)) {
                return [$m[1], (string) $u->getKey()];
            }
        }

        return null;
    }

    /** A thing that is new to the house: kept by the kilo, the litre or the piece, whatever small unit it was bought in. */
    public static function add(string $name, Unit $unit): Item
    {
        $base = $unit->is_base ? $unit : (Unit::query()->where('dimension', $unit->dimension)->where('is_base', true)->first() ?? $unit);
        $category = ProductCategory::query()->active()->where('key', 'grocery')->value('id') ?? ProductCategory::query()->active()->value('id');

        return ItemBook::create(['item_type' => 'goods', 'name' => $name, 'category_id' => $category, 'base_unit_id' => $base->getKey(), 'track_stock' => true, 'sell_price' => null]);
    }

    /** What the last purchase of each thing did cost, for one of its smallest unit. @return array<string, array{paisa: int, day: string}> item id => */
    public static function last(Business $b): array
    {
        $rows = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $b->getKey())->where('v.voucher_type', 'purchase')->where('v.status', Voucher::POSTED)->where('l.line_kind', 'item')->where('l.qty_base', '>', 0)->where('l.amount_paisa', '>', 0)
            ->selectRaw('distinct on (l.item_id) l.item_id, v.voucher_date as day, l.amount_paisa - coalesce(l.discount_paisa, 0) as paisa, l.qty_base')->orderBy('l.item_id')->orderByDesc('v.voucher_date')->orderByDesc('v.created_at')->orderByDesc('l.line_no')->get();

        return $rows->mapWithKeys(fn (object $r) => [(string) $r->item_id => ['paisa' => self::rate((int) $r->paisa, Num::parse((string) $r->qty_base, Num::QTY)), 'day' => substr((string) $r->day, 0, 10)]])->all();
    }

    /** Paisa for one whole unit out of a sum and a quantity in thousandths. */
    public static function rate(int $paisa, int $milli): int
    {
        return $milli > 0 ? Num::mulDiv($paisa, 1000, $milli) : 0;
    }

    /** "৳750 / কেজি" */
    public static function price(int $paisa, Item $item): string
    {
        return Money::show($paisa).' / '.$item->unitSymbol();
    }

    private static function plain(string $word): string
    {
        return mb_strtolower((string) preg_replace('/[\s.()]+/u', '', (string) BanglaInput::text($word)));
    }
}
