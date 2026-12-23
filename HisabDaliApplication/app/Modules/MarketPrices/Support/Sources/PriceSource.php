<?php

namespace App\Modules\MarketPrices\Support\Sources;

/**
 * M29.01 A service outside that gives market prices. None is built in: no
 * open one with a contract was found (December 2026). To add one:
 *
 *  1. write a class here that implements this interface; its key (password)
 *     is kept encrypted the way OnlinePayments keeps those of a gateway, and
 *     it calls with short timeouts;
 *  2. name the class in config('hisabdali.market_prices.source');
 *  3. the admin then can switch it on at /admin/market_prices/settings, and it
 *     is asked once a day (routes/console.php).
 *
 * Rows that do not fit (unknown market or product, wrong unit) are left out
 * and counted; none of them stops the others. Added by hand (batch 25).
 */
interface PriceSource
{
    /** A short name for the log. */
    public function key(): string;

    /**
     * What it says of a day.
     *
     * @return iterable<array{market_id: string, product: string, kind: string, unit: string, low: int, high: int}> product = the code of a price_subject, sums in paisa for one unit
     */
    public function prices(string $day): iterable;
}
