<?php

namespace App\Modules\BookGoods\Support;

use RuntimeException;

/** Something the pages of books refuse; the words are lang book_goods.errors.<reason>. Added by hand (batch 39). */
final class BookException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'form')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('book_goods.errors.'.$this->reason, $this->values);
    }
}
