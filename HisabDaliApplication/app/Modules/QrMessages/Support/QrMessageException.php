<?php

namespace App\Modules\QrMessages\Support;

use RuntimeException;

/** Something that writing from a QR page refuses; the words are lang qr_messages.errors.<reason>. Added by hand (batch 23). */
final class QrMessageException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'body')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('qr_messages.errors.'.$this->reason, $this->values);
    }
}
