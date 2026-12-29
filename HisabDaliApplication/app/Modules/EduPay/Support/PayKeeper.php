<?php

namespace App\Modules\EduPay\Support;

use App\Models\Voucher;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduPay\Models\EduPayLine;
use App\Modules\EduPay\Models\EduPayPayment;
use App\Modules\EduPay\Models\EduPaySlip;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M74.04 A voucher of a teacher's pay taken back, from whatever page: his
 * classes and students can be reckoned again. A slip goes back only while its
 * money was not given: else more would have been given than earned. Whether
 * money given still stands is read from its voucher. Added by hand (batch 44).
 */
final class PayKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        $slip = $voucher->voucher_type === 'coaching_pay' ? self::rowOf($voucher) : null;

        if (! $slip instanceof EduPaySlip) {
            return;
        }

        $teacher = EduTeacher::query()->withoutGlobalScope('business')->whereKey($slip->teacher_id)->with('party')->lockForUpdate()->firstOrFail();
        Pays::owedTo($teacher) >= $slip->total_paisa || throw new VoucherException('edu_paid_first', __('edu_pay.errors.paid_first', ['name' => $teacher->name()]), ['field' => 'reason']);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $slip = $voucher->voucher_type === 'coaching_pay' ? self::rowOf($voucher) : null;

        if ($slip instanceof EduPaySlip) {
            EduPaySlip::query()->withoutGlobalScope('business')->whereKey($slip->getKey())->whereNull('undone_at')->update(['undone_at' => now(), 'updated_at' => now()]);
            EduPayLine::query()->withoutGlobalScope('business')->where('slip_id', $slip->getKey())->whereNull('undone_at')->update(['undone_at' => now(), 'updated_at' => now()]);
        }
    }

    public static function rowOf(Voucher $voucher): EduPaySlip|EduPayPayment|null
    {
        return match ($voucher->voucher_type) {
            'coaching_pay' => EduPaySlip::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('teacher.party')->first(),
            'coaching_pay_out' => EduPayPayment::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('teacher.party')->first(),
            default => null,
        };
    }
}
