<?php

namespace App\Modules\OnlinePayments\Gateways;

/** M18.06 What a payment company says about money that goes back. Added by hand (batch 16). */
final class PaidBack
{
    public const DONE = 'done';

    /** Asked for, or nobody can say yet. */
    public const WAITING = 'waiting';

    /** The company says it did not and will not send it. */
    public const REFUSED = 'refused';

    /** @param string|null $ref the company's own number of the refund */
    public function __construct(public readonly string $state, public readonly ?string $ref = null, public readonly ?string $why = null) {}
}
