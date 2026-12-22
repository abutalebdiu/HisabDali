<?php

namespace App\Modules\GatewayRecon\Support;

use RuntimeException;

/** M18.06 Why a statement cannot be read or closed; words in lang gateway_statement.errors.*. Added by hand (batch 16). */
final class StatementException extends RuntimeException
{
    /** @param array<string, mixed> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'file')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('gateway_statement.errors.'.$this->reason, $this->values);
    }
}
