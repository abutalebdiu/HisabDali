<?php

namespace App\Modules\ShopOffers\Support;

use RuntimeException;

/** Something an offer refuses; the words are lang shop_offer.errors.<reason>. Added by hand (batch 18). */
final class PromotionException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'offer')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('shop_offer.errors.'.$this->reason, $this->values);
    }
}
