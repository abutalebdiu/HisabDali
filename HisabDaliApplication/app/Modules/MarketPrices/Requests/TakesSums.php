<?php

namespace App\Modules\MarketPrices\Requests;

use App\Modules\Ledger\Support\Money;

/** M29.01 The one or two sums of a price form ("low", "high"), as paisa. Added by hand (batch 25). */
trait TakesSums
{
    /** @return array{0: int, 1: ?int} */
    public function sums(): array
    {
        return [Money::toPaisa((string) $this->validated('low')), filled($this->validated('high')) ? Money::toPaisa((string) $this->validated('high')) : null];
    }
}
