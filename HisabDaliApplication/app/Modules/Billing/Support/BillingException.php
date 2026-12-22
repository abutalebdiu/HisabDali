<?php

namespace App\Modules\Billing\Support;

use DomainException;

/**
 * Why a fee action was refused (M32.01, M32.03), with its text for the
 * person: BillingException('open_invoice') → __('billing.errors.open_invoice').
 * Added by hand.
 */
final class BillingException extends DomainException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public function text(): string
    {
        return __('billing.errors.'.$this->reason);
    }
}
