<?php

namespace App\Modules\BigListings\Support;

use RuntimeException;

/** M15.14 A step that cannot be done, with a reason the person reads (lang big_listings.errors.*) and the field it belongs to. Added by hand (batch 17). */
final class BigListingException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'big')
    {
        parent::__construct('big_listings.'.$reason);
    }

    public function userMessage(): string
    {
        return (string) __('big_listings.errors.'.$this->reason, $this->values);
    }
}
