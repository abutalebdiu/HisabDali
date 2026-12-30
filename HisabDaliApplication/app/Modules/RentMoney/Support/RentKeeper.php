<?php

namespace App\Modules\RentMoney\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentMoney\Support\Types\RentMoveType;
use App\Modules\RentMoney\Support\Types\RentType;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Facades\DB;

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
        self::generalMoney($voucher);

        if (self::$knowing || ! in_array($voucher->voucher_type, ['rent_advance', 'rent_start', 'rent_move'], true)) {
            return;
        }

        RentSettings::lock(Business::query()->findOrFail($voucher->business_id));
        $here = (new RentTenancy)->forceFill(['business_id' => $voucher->business_id, 'party_id' => $voucher->party_id, 'unit_id' => $voucher->asset_id]);
        // What this entry put on the unit it names.
        $put = collect(RentBooks::moves($here))->firstWhere('voucher_id', (string) $voucher->getKey())['advance'] ?? 0;
        $put > 0 && RentBooks::advance($here) - $put < 0 && throw new VoucherException('rent_advance_used', __('rent_money.errors.advance_used_undo'));
    }

    /** Batch 51: money of a general page that was set against rent since then; first that is taken back, on the account of the tenant. */
    private static function generalMoney(Voucher $voucher): void
    {
        if ($voucher->party_id === null || $voucher->asset_id !== null || str_starts_with((string) $voucher->voucher_type, 'rent_')
            || ! RentTenancy::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('party_id', $voucher->party_id)->exists()) {
            return;
        }

        $put = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.entry_id', $voucher->journal_entry_id)->where('a.code', RentType::DUE)->where('l.party_id', $voucher->party_id)->whereNull('l.asset_id')->selectRaw('COALESCE(SUM(l.credit - l.debit), 0) as s')->value('s');

        if ($put <= 0) {
            return;
        }

        // First the lock, then the look: somebody may be setting this very money against a bill (RentEntries::place).
        $business = Business::query()->findOrFail($voucher->business_id);
        RentSettings::lock($business);

        if (! Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('party_id', $voucher->party_id)->where('voucher_type', 'rent_move')->where('status', Voucher::POSTED)->whereNotNull('meta->'.RentMoveType::GENERAL)->exists()) {
            return;
        }

        (RentBooks::dues($business)[RentBooks::key((string) $voucher->party_id)] ?? 0) + $put > 0 && throw new VoucherException('rent_general_used', __('rent_money.errors.general_used_undo'));
    }

    public static function afterReverse(Voucher $voucher): void {}
}
