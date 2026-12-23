<?php

namespace App\Modules\Livestock\Support;

use RuntimeException;

/** Something the pages of animals and ponds refuse; the words are lang livestock.errors.<reason>. Added by hand (batch 25). */
final class LivestockException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('livestock.errors.'.$this->reason, $this->values);
    }
}
