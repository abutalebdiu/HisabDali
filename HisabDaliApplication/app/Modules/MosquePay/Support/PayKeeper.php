<?php

namespace App\Modules\MosquePay\Support;

use App\Models\Voucher;
use App\Modules\MosquePay\Models\MosquePayment;
use App\Modules\MosquePay\Models\MosqueWage;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M48.03 A voucher of the pay taken back, from whatever page: the month can
 * be written again. A month goes back only while it was not paid: else more
 * would have been given than earned. Added by hand (batch 30).
 */
final class PayKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        $row = self::rowOf($voucher);

        if ($row === null) {
            return;
        }

        $staff = Staff::lock($row->staff);

        if ($row instanceof MosqueWage && MosquePay::owedTo($staff) < $row->total_paisa) {
            throw new VoucherException('mosque_paid_first', PayHouses::say('errors.paid_first', ['name' => $staff->name()]), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (in_array($voucher->voucher_type, ['mosque_wage', 'school_wage', 'chamber_wage'], true)) {
            MosqueWage::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereNull('undone_at')->update(['undone_at' => now(), 'updated_at' => now()]);
        }
    }

    public static function rowOf(Voucher $voucher): MosqueWage|MosquePayment|null
    {
        return match ($voucher->voucher_type) {
            'mosque_wage', 'school_wage', 'chamber_wage' => MosqueWage::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('staff.party')->first(),
            'mosque_wage_pay', 'school_wage_pay', 'chamber_wage_pay' => MosquePayment::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('staff.party')->first(),
            default => null,
        };
    }
}
