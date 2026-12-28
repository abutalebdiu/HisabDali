<?php

namespace App\Modules\BookGoods\Support;

/** M66.01, M66.02 Settings of a shop of books and stationery (config hisabdali.book_shop) with what holds when one is missing. Added by hand (batch 39). */
final class BookSettings
{
    private const DEFAULTS = [
        // Days without a sale after which a good in stock is called slow.
        'slow_days' => 90,
        // Rows of the sheet for many goods at once.
        'sheet_rows' => 20,
        // Most quick keys of a shop.
        'keys_max' => 60,
        // Rows of a list on the page of what sells.
        'top_rows' => 100,
    ];

    public static function get(string $key): int
    {
        return max(1, (int) (config('hisabdali.book_shop.'.$key) ?? self::DEFAULTS[$key]));
    }
}
