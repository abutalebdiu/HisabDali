<?php

namespace App\Modules\Purchases\Support;

use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use App\Support\Display;

/**
 * Small text helpers of the purchase pages and ledger descriptions. Ledger
 * descriptions are always written in Bangla ("কেনা: ইউরিয়া ২ বস্তা",
 * BR-M13.11-09), whatever the page language.
 */
final class PurchaseText
{
    private const BN = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    /** Paisa as "৳১,২৫০.৫০" in the page language. */
    public static function money(int $paisa): string
    {
        return Display::money(Num::taka($paisa));
    }

    /** "1.500" → "1.5", for form values. */
    public static function plain(string $decimal): string
    {
        return str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal;
    }

    /** Bangla line description: "<prefix>: ইউরিয়া ২ বস্তা". */
    public static function lineMemo(string $key, Item $item, mixed $line): string
    {
        $unit = data_get($line, 'unit_id') ? \App\Models\Unit::query()->find(data_get($line, 'unit_id')) : null;
        $qty = strtr(self::plain(Num::format(Num::parse((string) data_get($line, 'qty', '0'), Num::QTY), 3)), self::BN);

        return mb_substr(__($key, ['item' => $item->name, 'qty' => $qty, 'unit' => $unit?->name_bn ?? ''], 'bn'), 0, 200);
    }
}
