<?php

namespace App\Modules\MarketPrices\Support\Sources;

/** M29.01 A price service for tests: gives the rows it was handed. Added by hand (batch 25). */
final class FakePrices implements PriceSource
{
    /** @var list<array<string, mixed>> */
    public static array $rows = [];

    public function key(): string
    {
        return 'fake';
    }

    public function prices(string $day): iterable
    {
        return self::$rows;
    }
}
