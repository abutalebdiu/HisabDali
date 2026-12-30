<?php

namespace App\Modules\FishCycles\Support;

use RuntimeException;

/** Something the pages of FishCycles refuse; the words are lang fish_cycles.errors.<reason>. Added by hand (batch 47). */
final class CycleException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('fish_cycles.errors.'.$this->reason, $this->values);
    }
}
