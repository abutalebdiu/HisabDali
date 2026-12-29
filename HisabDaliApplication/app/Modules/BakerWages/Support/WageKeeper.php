<?php

namespace App\Modules\BakerWages\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\BakerWages\Models\BakerWagePayment;
use App\Modules\BakerWages\Models\BakerWageRun;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M67.05 A voucher of the wages is taken back, from whatever page: the batches of a reckoning are free again; a payment follows its voucher by itself. A batch whose wage is reckoned is not taken back before that reckoning is. Added by hand (batch 40). */
final class WageKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        in_array($voucher->voucher_type, WageBook::TYPES, true) && WageBook::lock((string) $voucher->business_id);

        // The business first, as Reckon::keep() has it when it comes to the batches.
        $voucher->voucher_type === 'bake_run' && Business::query()->whereKey($voucher->business_id)->lockForUpdate()->first();

        // The row of the batch is locked, not the wages: Reckon::keep() waits for it and looks again.
        if ($voucher->voucher_type === 'bake_run' && BakeBatch::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->lockForUpdate()->get()->contains(fn (BakeBatch $b) => Work::reckoned($b))) {
            throw new VoucherException('baker_wage_reckoned', __('baker_wages.errors.batch_paid'));
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'baker_wage' && ($run = self::run($voucher)) !== null && $run->stands()) {
            Reckon::free($run);
        }
    }

    /** Whose voucher is it? For the page of a voucher. */
    public static function partyId(Voucher $voucher): ?string
    {
        $row = match ($voucher->voucher_type) {
            'baker_wage' => self::run($voucher),
            'baker_wage_pay' => BakerWagePayment::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first(),
            default => null,
        };

        return $row === null ? null : (string) $row->party_id;
    }

    private static function run(Voucher $voucher): ?BakerWageRun
    {
        return BakerWageRun::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
    }
}
