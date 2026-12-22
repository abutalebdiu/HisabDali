<?php

namespace App\Modules\DailyDeposits\Support;

use RuntimeException;

/** Something the daily deposit refuses; the words are lang daily_deposits.errors.<reason>. Added by hand (batch 21). */
final class DailyException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'deposit')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('daily_deposits.errors.'.$this->reason, $this->values);
    }
}
