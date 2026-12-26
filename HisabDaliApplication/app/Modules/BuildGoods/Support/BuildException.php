<?php

namespace App\Modules\BuildGoods\Support;

use RuntimeException;

/** Something the pages of building materials refuse; the words are lang build_goods.errors.<reason>. Added by hand (batch 38). */
final class BuildException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('build_goods.errors.'.$this->reason, $this->values);
    }
}
