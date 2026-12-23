<?php

namespace App\Modules\MarketPrices\Support;

use RuntimeException;

/** M29.01 A price or a market that cannot be taken, in words for the person (market_prices.errors.*); $field is the field of the form it belongs to. Added by hand (batch 25). */
final class PriceException extends RuntimeException
{
    public function __construct(public readonly string $reason, array $replace = [], public readonly string $field = 'low')
    {
        parent::__construct((string) __('market_prices.errors.'.$reason, $replace));
    }
}
