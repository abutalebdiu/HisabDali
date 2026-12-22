<?php

namespace App\Modules\ShopChats\Support;

use RuntimeException;

/** Something the chat refuses; the words are lang shop_chat.errors.<reason>. Added by hand (batch 17). */
final class ChatException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'body')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('shop_chat.errors.'.$this->reason, $this->values);
    }
}
