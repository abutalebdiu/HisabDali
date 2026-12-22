<?php

namespace App\Modules\BankRecon\Support;

use RuntimeException;

/** M13.16 A step the rules refuse; the words are lang "bank_recons.errors.<reason>", shown under $field. Added by hand (batch 15). */
final class ReconException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'recon')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('bank_recons.errors.'.$this->reason, $this->values);
    }
}
