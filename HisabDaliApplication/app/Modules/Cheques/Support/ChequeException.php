<?php

namespace App\Modules\Cheques\Support;

use RuntimeException;

/**
 * A cheque step the rules refuse (wrong status, date before the cheque
 * date, no bank account ...). The message is lang "cheques.errors.<reason>";
 * field is the form field it shows under. Added by hand (batch 9).
 */
class ChequeException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly array $values = [],
        public readonly string $field = 'on_date',
    ) {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return __('cheques.errors.'.$this->reason, $this->values);
    }

    public function field(): string
    {
        return $this->field;
    }
}
