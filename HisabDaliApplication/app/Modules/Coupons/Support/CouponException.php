<?php

namespace App\Modules\Coupons\Support;

use RuntimeException;

/** Something a coupon refuses; the words are lang coupon.errors.<reason>. Added by hand (batch 18). */
final class CouponException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'coupon')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('coupon.errors.'.$this->reason, $this->values);
    }
}
