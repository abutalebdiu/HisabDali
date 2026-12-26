<?php

namespace App\Modules\BuildGoods\Support;

use App\Models\Business;
use App\Modules\BuildGoods\Models\BuildGood;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;

/**
 * M64.01 "How much is it?": a quantity typed in one unit in all the others,
 * the price of one of each at the shop's price, and what the scale says
 * beside what the book says. Nothing is saved. Added by hand (batch 38).
 */
final class Reckoner
{
    /**
     * @return array{base: string, rows: list<array{id: string, key: string, name: string, qty: string, one: ?int}>, typed: array{name: string, qty: string}, total: ?int, book: ?array{kg: int, scale: ?int, more: int, percent: string, metre: ?string}}|null
     */
    public static function of(Business $b, BuildGood $good, string $qty, string $unitId, ?string $scale = null): ?array
    {
        $item = $good->item;
        $units = BuildUnits::spokenUnits($b, $item);
        $milli = Num::parse($qty, Num::QTY);

        if (! isset($units[$unitId]) || $milli <= 0) {
            return null;
        }

        $base = Num::toBase($milli, $units[$unitId]['factor']);
        $sell = $item->sell_price === null || (float) $item->sell_price <= 0 ? null : Num::parse((string) $item->sell_price, 2);
        // What a sale would ask for one: the price of the base unit times the factor, in whole paisa.
        $one = fn (int $factor) => $sell === null ? null : Num::mulDiv($sell, $factor, 1000000);
        $rows = [];

        foreach (BuildUnits::everywhere($b, $item, $base) as $id => $u) {
            $rows[] = ['id' => $id, 'key' => $u['key'], 'name' => $u['name'], 'qty' => $id === $unitId ? Num::format($milli, 3) : $u['qty'], 'one' => $one($u['factor'])];
        }

        $rate = $one($units[$unitId]['factor']);

        return ['base' => Num::format($base, 3), 'rows' => $rows, 'typed' => ['name' => BuildUnits::word($units[$unitId]['key']), 'qty' => Num::format($milli, 3)], 'total' => $rate === null ? null : Num::mulDiv($milli, $rate, 1000),
            'book' => self::book($good, $units, $base, $scale)];
    }

    /** "৳95.50" as people read it; "" when the item has no price. */
    public static function money(?int $paisa): string
    {
        return $paisa === null ? '' : Money::show($paisa);
    }

    /** @param array<string, array{label: string, factor: int, key: string}> $units @return array{kg: int, scale: ?int, more: int, percent: string, metre: ?string}|null */
    private static function book(BuildGood $good, array $units, int $base, ?string $scale): ?array
    {
        $kg = collect($units)->firstWhere('key', 'kg');

        if ($kg === null || $scale === null || $scale === '') {
            return null;
        }

        $book = Num::mulDiv($base, 1000000, $kg['factor']);
        $on = Num::parse($scale, Num::QTY);
        $metre = $good->kind === 'rod' && $good->kg_metre !== null && $book > 0 ? Num::format(Num::mulDiv(Num::parse((string) $good->kg_metre, 4), $on, $book), 4) : null;

        return $book <= 0 || $on <= 0 ? null : ['kg' => $book, 'scale' => $on, 'more' => $on - $book, 'percent' => Num::format(abs(Num::mulDiv($on - $book, 10000, $book)), 2), 'metre' => $metre];
    }
}
