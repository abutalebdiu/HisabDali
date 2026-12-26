<?php

namespace App\Modules\PhoneGoods\Support;

use RuntimeException;

/** Something the pages of phone goods refuse; the words are lang phone_goods.errors.<reason>. Added by hand (batch 38). */
final class PhoneGoodException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('phone_goods.errors.'.$this->reason, $this->values);
    }
}
