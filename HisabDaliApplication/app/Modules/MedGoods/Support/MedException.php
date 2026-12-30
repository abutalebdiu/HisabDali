<?php

namespace App\Modules\MedGoods\Support;

use RuntimeException;

/** Something the pages of medicines refuse; the words are lang med_goods.errors.<reason>. Added by hand (batch 46). */
final class MedException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('med_goods.errors.'.$this->reason, $this->values);
    }
}
