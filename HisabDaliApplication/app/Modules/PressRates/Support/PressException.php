<?php

namespace App\Modules\PressRates\Support;

use RuntimeException;

/** Something a rate, an estimate or a job of a press refuses; the words are lang press_rates.errors.<reason>. Added by hand (batch 28). */
final class PressException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'press')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('press_rates.errors.'.$this->reason, $this->values);
    }
}
