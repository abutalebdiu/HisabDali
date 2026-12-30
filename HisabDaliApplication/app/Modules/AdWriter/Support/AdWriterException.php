<?php

namespace App\Modules\AdWriter\Support;

use RuntimeException;

/** Something the writing help for ads refuses; the words are lang ad_writer.no_ai.<reason>. Added by hand (batch 48). */
final class AdWriterException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return AdWriterSettings::why($this->reason, $this->values);
    }
}
