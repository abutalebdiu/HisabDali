<?php

namespace App\Modules\AdBoosts\Support;

use RuntimeException;

/** Something AdOrders or AdLife refuses; the words are lang ad_boosts.errors.<reason>. Added by hand (batch 20). */
final class AdBoostException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'boost')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('ad_boosts.errors.'.$this->reason, $this->values);
    }
}
