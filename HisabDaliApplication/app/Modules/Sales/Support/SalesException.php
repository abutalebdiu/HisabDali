<?php

namespace App\Modules\Sales\Support;

use RuntimeException;

/**
 * A sale, collection or return the form refuses before it reaches the
 * voucher engine. The message is lang "<file>.errors.<reason>" (sales,
 * collections or sale_returns); field is the form field it shows under.
 */
class SalesException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly array $values = [],
        public readonly string $field = 'lines',
        public readonly string $langFile = 'sales',
    ) {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return __($this->langFile.'.errors.'.$this->reason, $this->values);
    }
}
