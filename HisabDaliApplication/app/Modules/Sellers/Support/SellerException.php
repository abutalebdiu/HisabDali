<?php

namespace App\Modules\Sellers\Support;

use RuntimeException;

/**
 * Something the seller services refuse. The message is lang
 * "sellers.errors.<reason>"; field is the form field it shows under.
 * Added by hand (batch 10).
 */
final class SellerException extends RuntimeException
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
        return (string) __('sellers.errors.'.$this->reason, $this->values);
    }
}
