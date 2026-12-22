<?php

namespace App\Modules\OrderReturns\Support;

use RuntimeException;

/** Something a return is refused for: lang order_return.errors.<reason>. Added by hand (batch 13). */
final class OrderReturnException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'lines')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('order_return.errors.'.$this->reason, $this->values);
    }
}
