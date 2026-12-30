<?php

namespace App\Modules\Hatchery\Support;

use RuntimeException;

/** M85.05 Something the pages of the hatchery refuse; the words are lang hatchery.errors.<reason>. Added by hand (batch 47). */
final class HatchException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('hatchery.errors.'.$this->reason, $this->values);
    }
}
