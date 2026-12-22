<?php

namespace App\Modules\SellerOrders\Requests;

/**
 * M17.03 The buyer has it: the account the money went into, or who has it
 * while it is not paid yet: the carrier ("later") or the buyer, who owes it
 * (M18.01, batch 14). Added by hand (batch 13).
 */
class OrderDeliveredRequest extends OrderPickupRequest
{
    public const LATER = 'later';

    public const OWES = 'owes';

    protected function accounts(): array
    {
        return [self::LATER, self::OWES, ...parent::accounts()];
    }

    public function accountId(): ?string
    {
        return in_array($this->validated('account_id'), [null, self::LATER, self::OWES], true) ? null : (string) $this->validated('account_id');
    }

    public function door(): array
    {
        return parent::door() + ['holder' => $this->validated('account_id') === self::OWES ? 'buyer' : 'carrier'];
    }
}
