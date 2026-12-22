<?php

namespace App\Modules\Listings\Support;

use RuntimeException;

/**
 * Something the listing services refuse. The message is lang
 * "online_listings.errors.<reason>"; field is the form field it shows
 * under. Added by hand (batch 12).
 */
final class ListingException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly array $values = [],
        public readonly string $field = 'status',
    ) {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('online_listings.errors.'.$this->reason, $this->values);
    }
}
