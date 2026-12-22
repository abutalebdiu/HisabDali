<?php

namespace App\Modules\CodRemits\Support;

use RuntimeException;

/** Something CodRemits refuses; the words are lang cod_remit.errors.<reason>. Added by hand (batch 16). */
final class CodRemitException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'remit')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('cod_remit.errors.'.$this->reason, $this->values);
    }
}
