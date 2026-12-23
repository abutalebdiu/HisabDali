<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Hr\Models\Employee;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M79.10 Vouchers of tax, provident fund and gratuity that are reversed,
 * from whatever page: their rows are undone with them, and it is refused
 * when somebody's fund or gratuity would stand under zero because the money
 * has gone on already. Added by hand (batch 26).
 */
final class StaffFundKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void {}

    public static function afterReverse(Voucher $voucher): void
    {
        $short = match ($voucher->voucher_type) {
            'staff_fund_in', 'staff_fund_out' => PfBook::undoVoucher($voucher),
            'gratuity_set' => self::gratuityShort($voucher),
            default => [],
        };

        if ($voucher->voucher_type === 'staff_tax_deposit') {
            TaxDeposits::undone($voucher);
        }

        if ($short !== []) {
            throw new VoucherException('fund_moved', __('staff_funds.errors.fund_moved', ['names' => implode(', ', array_slice($short, 0, 5))]), ['field' => 'reason']);
        }
    }

    /** @return list<string> */
    private static function gratuityShort(Voucher $voucher): array
    {
        $parties = $voucher->lines()->pluck('party_id')->filter()->map(fn ($id) => (string) $id)->values()->all();
        $bad = array_keys(array_filter(PfBook::ledger(Business::query()->findOrFail($voucher->business_id), 'gratuity', $parties), fn (int $v) => $v < 0));

        return $bad === [] ? [] : Employee::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereIn('party_id', $bad)->with('party')->get()->map(fn (Employee $e) => $e->displayName())->values()->all();
    }
}
