<?php

namespace App\Modules\FishDaily\Support;

use RuntimeException;

/** Something the daily pages of a fish farm refuse; the words are lang fish_daily.errors.<reason>. Added by hand (batch 47). */
final class FishDailyException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('fish_daily.errors.'.$this->reason, $this->values);
    }
}
