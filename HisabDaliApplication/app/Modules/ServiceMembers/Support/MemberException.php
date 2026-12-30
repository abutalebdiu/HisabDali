<?php

namespace App\Modules\ServiceMembers\Support;

use RuntimeException;

/** Something MemberOrders or MemberDiscounts refuses; the words are lang service_members.errors.<reason>. Added by hand (batch 48). */
final class MemberException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'state')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('service_members.errors.'.$this->reason, $this->values);
    }
}
