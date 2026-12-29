<?php

namespace App\Modules\EventCosts\Support;

use App\Modules\SalonSupplies\Support\SupplyException;
use RuntimeException;

/** Something the costs of an event refuse; the words are lang event_costs.errors.<reason>. Added by hand (batch 40). */
final class EventCostException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    /** A row of goods that SalonSupplies\Support\Recipes::resolve() refused, in the words of this module. */
    public static function item(SupplyException $e): self
    {
        return new self('item_'.$e->reason, $e->values, $e->field);
    }

    public function userMessage(): string
    {
        return (string) __('event_costs.errors.'.$this->reason, $this->values);
    }
}
