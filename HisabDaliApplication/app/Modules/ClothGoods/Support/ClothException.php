<?php

namespace App\Modules\ClothGoods\Support;

use RuntimeException;

/** Something the pages of clothes refuse; the words are lang cloth_goods.errors.<reason>. Added by hand (batch 37). */
final class ClothException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('cloth_goods.errors.'.$this->reason, $this->values);
    }
}
