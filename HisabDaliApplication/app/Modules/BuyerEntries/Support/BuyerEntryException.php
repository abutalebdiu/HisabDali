<?php

namespace App\Modules\BuyerEntries\Support;

/** Why it cannot be written in the buyer's books, in plain words for the buyer (lang buyer_entries.errors.<reason>). Added by hand (batch 13). */
final class BuyerEntryException extends \RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, array $values = [])
    {
        parent::__construct((string) __('buyer_entries.errors.'.$reason, $values));
    }
}
