<?php

namespace App\Modules\SetOffs\Support;

use RuntimeException;

/** Something the setting off refuses; the words are lang set_offs.errors.<reason>. Added by hand (batch 35). */
final class SetOffException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'goods')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('set_offs.errors.'.$this->reason, $this->values);
    }
}
