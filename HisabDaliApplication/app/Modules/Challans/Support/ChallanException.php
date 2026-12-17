<?php

namespace App\Modules\Challans\Support;

use RuntimeException;

/**
 * A challan the service refuses. The message is lang
 * "challans.errors.<reason>"; field is the form field it shows under.
 * Added by hand.
 */
final class ChallanException extends RuntimeException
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
        return (string) __('challans.errors.'.$this->reason, $this->values);
    }
}
