<?php

namespace App\Modules\Livestock\Support;

use App\Models\Voucher;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M30.02 The voucher of a record of feed or treatment goes only with the record. Added by hand (batch 25). */
final class RecordKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (self::recordOf($voucher)?->isCancelled() === false) {
            throw new VoucherException('record_first', __('livestock.errors.from_record'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void {}

    /** The record behind a voucher, or null. */
    public static function recordOf(Voucher $voucher): ?LivestockRecord
    {
        return in_array($voucher->voucher_type, ['expense', 'livestock_use'], true) ? LivestockRecord::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with(['unitRow.asset', 'batch.operation'])->first() : null;
    }
}
