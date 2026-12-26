<?php

namespace App\Modules\SiteDeliveries\Support;

use RuntimeException;

/** Something the pages of deliveries refuse; the words are lang site_deliveries.errors.<reason>. Added by hand (batch 38). */
final class DeliveryException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('site_deliveries.errors.'.$this->reason, $this->values);
    }
}
