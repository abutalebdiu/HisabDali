<?php

namespace App\Modules\FishPonds\Support;

use App\Models\Voucher;
use App\Modules\FishPonds\Models\FishLease;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M85.01 The money of a lease taken back on the page of its voucher: the day it was for is open again. Added by hand (batch 47). */
final class LeaseKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void {}

    public static function afterReverse(Voucher $voucher): void
    {
        $id = $voucher->voucher_type === 'expense' ? $voucher->metaValue('fish_lease.id') : null;
        $lease = is_string($id) ? FishLease::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->find($id) : null;
        $lease === null || Leases::settle($lease, (string) $voucher->metaValue('fish_lease.due') ?: null);
    }
}
