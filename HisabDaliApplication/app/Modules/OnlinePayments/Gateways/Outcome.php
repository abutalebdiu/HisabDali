<?php

namespace App\Modules\OnlinePayments\Gateways;

/** M18.03 What a payment company says about one payment. Added by hand (batch 15). */
final class Outcome
{
    public const PAID = 'paid';

    /** Paid, but the company itself warns about it. */
    public const RISKY = 'risky';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    /** Nothing happened yet. */
    public const WAITING = 'waiting';

    /** @param array<string, mixed> $said for the payment's history: no keys, no tokens, no card number */
    public function __construct(
        public readonly string $state,
        public readonly ?string $txnId = null,
        public readonly ?int $paisa = null,
        public readonly array $said = [],
    ) {}

    public function hasMoney(): bool
    {
        return in_array($this->state, [self::PAID, self::RISKY], true);
    }
}
