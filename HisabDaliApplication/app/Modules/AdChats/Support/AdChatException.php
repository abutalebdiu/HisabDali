<?php

namespace App\Modules\AdChats\Support;

use RuntimeException;

/** Something that getting in touch about an ad refuses; the words are lang ad_chat.errors.<reason>. Added by hand (batch 20). */
final class AdChatException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'contact')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('ad_chat.errors.'.$this->reason, $this->values);
    }
}
