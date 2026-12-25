<?php

namespace App\Modules\RentMoney\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M55 An entry with a tenant taken back, from whatever page: an advance that
 * was given back or used for rent since then stays, else less than nothing
 * would be held. Everything else is read from the vouchers that stand. Added
 * by hand (batch 34).
 */
final class RentKeeper implements VoucherKeeper
{
    private static bool $knowing = false;

    /** RentEntries::start() has looked already; it puts another entry in place at once. */
    public static function knowing(callable $do): mixed
    {
        self::$knowing = true;

        try {
            return $do();
        } finally {
            self::$knowing = false;
        }
    }

    public static function beforeReverse(Voucher $voucher): void
    {
        if (self::$knowing || ! in_array($voucher->voucher_type, ['rent_advance', 'rent_start', 'rent_move'], true)) {
            return;
        }

        RentSettings::lock(Business::query()->findOrFail($voucher->business_id));
        $here = (new RentTenancy)->forceFill(['business_id' => $voucher->business_id, 'party_id' => $voucher->party_id, 'unit_id' => $voucher->asset_id]);
        // What this entry put on the unit it names.
        $put = collect(RentBooks::moves($here))->firstWhere('voucher_id', (string) $voucher->getKey())['advance'] ?? 0;
        $put > 0 && RentBooks::advance($here) - $put < 0 && throw new VoucherException('rent_advance_used', __('rent_money.errors.advance_used_undo'));
    }

    public static function afterReverse(Voucher $voucher): void {}
}
