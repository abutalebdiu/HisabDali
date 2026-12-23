<?php

namespace App\Modules\ConCosts\Support;

use RuntimeException;

/** Something the pages of a site's costs refuse; the words are lang con_costs.errors.<reason>. Added by hand (batch 28). */
final class CostException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('con_costs.errors.'.$this->reason, $this->values);
    }
}
