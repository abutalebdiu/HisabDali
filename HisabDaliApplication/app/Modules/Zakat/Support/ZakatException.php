<?php

namespace App\Modules\Zakat\Support;

use RuntimeException;

/** M13.19 Something refused about zakat; the words are lang zakat.errors.<reason>. Added by hand (batch 26). */
final class ZakatException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'sheet')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('zakat.errors.'.$this->reason, $this->values);
    }
}
