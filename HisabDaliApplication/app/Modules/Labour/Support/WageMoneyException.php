<?php

namespace App\Modules\Labour\Support;

use RuntimeException;

/**
 * Money of a worker that cannot be written like this (M07.03): the words
 * are in wage_advances.errors or, for a question the person may say yes to,
 * wage_advances.asks. A question carries what a yes has to bring back, so
 * nobody says yes to another sum than the one he read. Added by hand (batch 50).
 */
final class WageMoneyException extends RuntimeException
{
    /** @param array<string, string> $values @param array<string, string|int> $ask name of the answer => its value */
    public function __construct(public readonly string $rule, public readonly array $values = [], public readonly string $field = 'amount', public readonly array $ask = [])
    {
        parent::__construct($rule);
    }

    public function isQuestion(): bool
    {
        return $this->ask !== [];
    }

    public function userMessage(): string
    {
        return (string) __('wage_advances.'.($this->isQuestion() ? 'asks.' : 'errors.').$this->rule, $this->values);
    }
}
