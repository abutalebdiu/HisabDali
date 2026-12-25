<?php

namespace App\Modules\MessMoney\Support\Types;

use App\Models\Voucher;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;

/** M54 What the entries on the account of a member (2230) share: a member stands on the voucher, and the log names no sum. Added by hand (batch 33). */
abstract class MessType extends BaseVoucherType
{
    public function auditPrefix(): string
    {
        return 'home.mess.'.substr($this->key(), 5);
    }

    public function auditsSum(): bool
    {
        return false;
    }

    protected function requireMember(Voucher $voucher): void
    {
        if ($voucher->party_id === null) {
            throw new VoucherException('mess_member', __('mess.errors.unknown_member'));
        }
    }
}
