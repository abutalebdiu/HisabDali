<?php

namespace App\Modules\SiteMessages\Support;

use RuntimeException;

/** Something SiteMessages refuses; the words are lang site_messages.errors.<reason>. Added by hand (batch 20). */
final class SiteMessageException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('site_messages.errors.'.$this->reason, $this->values);
    }
}
