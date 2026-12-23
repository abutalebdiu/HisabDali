<?php

namespace App\Modules\PriceBoard\Support;

use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\PriceNow;

/** M29.02 One thing on the board: its price now and how it moved. Added by hand (batch 25). */
final readonly class BoardRow
{
    public function __construct(
        public PriceSubject $subject,
        /** The unit the sums are shown in. */
        public string $unit,
        public ?PriceNow $now,
        /** @var array<int, ?array{day: string, was: int, now: int, diff: int, percent: float}> days back => what PriceBook::changes gave */
        public array $changes,
        /** Grown, in stock or followed by the own business. */
        public bool $own,
    ) {}
}
