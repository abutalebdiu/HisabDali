<?php

namespace App\Modules\Quotations\Support;

use RuntimeException;

/**
 * A quotation, order, invoice or advance the service refuses. The message
 * is lang "quotations.errors.<reason>"; field is the form field it shows
 * under. Added by hand.
 */
final class QuotationException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly array $values = [],
        public readonly string $field = 'lines',
    ) {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('quotations.errors.'.$this->reason, $this->values);
    }
}
