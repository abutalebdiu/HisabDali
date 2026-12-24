<?php

namespace App\Modules\RegularDues\Support;

use RuntimeException;

/** Something an agreement on regular dues refuses; the words are lang regular_dues.errors.<reason>. Added by hand (batch 30). */
final class DuesException extends RuntimeException
{
    /** @param array<string, string|int> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'amount')
    {
        parent::__construct((string) __('regular_dues.errors.'.$reason, $values));
    }

    public function userMessage(): string
    {
        return $this->getMessage();
    }
}
