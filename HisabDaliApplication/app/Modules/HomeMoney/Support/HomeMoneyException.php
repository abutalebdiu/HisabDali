<?php

namespace App\Modules\HomeMoney\Support;

use RuntimeException;

/** M52 A refusal in words the person reads (home_money.errors.*), told at a field. Added by hand (batch 32). */
class HomeMoneyException extends RuntimeException
{
    /** @param array<string, string> $with */
    public function __construct(string $key, array $with = [], public readonly string $field = 'amount')
    {
        parent::__construct((string) __('home_money.errors.'.$key, $with));
    }
}
