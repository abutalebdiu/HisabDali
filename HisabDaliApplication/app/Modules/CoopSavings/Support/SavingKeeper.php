<?php

namespace App\Modules\CoopSavings\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Collection;

/**
 * M49.02 A voucher of savings taken back, from whatever page: the rows
 * follow their voucher, so nothing has to be changed. Savings go back only
 * while they are still there: else more would have been paid back to the
 * member than was saved. Added by hand (batch 30).
 */
final class SavingKeeper implements VoucherKeeper
{
    public const TYPES = ['coop_saving', 'coop_saving_back'];

    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, self::TYPES, true)) {
            return;
        }

        Members::lock(Business::query()->findOrFail($voucher->business_id));

        if ($voucher->voucher_type !== 'coop_saving' || ! $voucher->fresh()?->isPosted()) {
            return;
        }

        foreach (self::rows($voucher) as $row) {
            if ($row->saving_paisa > 0 && Savings::bySeries($row->party)[$row->series] < $row->saving_paisa) {
                throw new VoucherException('coop_saving_spent', __('coop_savings.errors.spent', ['name' => $row->party->name]), ['field' => 'reason']);
            }
        }
    }

    public static function afterReverse(Voucher $voucher): void {}

    /** @return Collection<int, CoopSavingRow> */
    public static function rows(Voucher $voucher): Collection
    {
        return CoopSavingRow::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('party')->get();
    }
}
