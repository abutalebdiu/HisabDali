<?php

namespace App\Modules\RestBills\Support;

use RuntimeException;

/** Something the bill of a restaurant refuses; the words are lang rest_bills.errors.<reason>, shown at $field. Added by hand (batch 46). */
final class BillException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'lines')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('rest_bills.errors.'.$this->reason, $this->values);
    }
}
