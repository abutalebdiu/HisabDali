<?php

namespace App\Modules\IdentityChecks\Support;

use RuntimeException;

/** M80.13 Why a step of an identity check is not done; words: lang identity_checks.errors. Added by hand (batch 22). */
class IdentityException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $key, public readonly array $values = [], public readonly string $field = 'identity')
    {
        parent::__construct($key);
    }

    public function userMessage(): string
    {
        return (string) __('identity_checks.errors.'.$this->key, $this->values);
    }
}
