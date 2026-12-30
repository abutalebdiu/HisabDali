<?php

namespace App\Modules\RestMarket\Support;

use RuntimeException;

/** Something the market or the list for it refuses; the words are lang rest_market.errors.<reason>. Added by hand (batch 46). */
final class MarketException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('rest_market.errors.'.$this->reason, $this->values);
    }
}
