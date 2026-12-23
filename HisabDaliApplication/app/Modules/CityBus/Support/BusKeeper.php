<?php

namespace App\Modules\CityBus\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CityBus\Models\BusShare;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Support\Audit\Audit;

/**
 * M40.03 Vouchers of a bus that are reversed, from whatever page: the day
 * becomes a draft again, unless its income was shared or the day is over; a sharing is undone,
 * the last one of the bus only, and not when an owner was paid out of it.
 * Added by hand (batch 26).
 */
final class BusKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        try {
            if ($voucher->voucher_type === 'bus_day' && ($sheet = self::sheet($voucher)) !== null) {
                Sheets::lock((string) $sheet->asset_id);
                Sheets::shared((string) $sheet->asset_id, $sheet->day->toDateString()) !== null && throw new BusException('shared_first', [], 'reason');
                // Opened again, a day of closed books could not be settled any more.
                BusSettings::mustBeOpen(Business::query()->findOrFail($sheet->business_id), $sheet->day->toDateString());
            }
            if ($voucher->voucher_type === 'bus_share' && ($share = self::share($voucher)) !== null) {
                Sheets::lock((string) $share->asset_id);
                Sharing::mayUndo($share);
            }
        } catch (BusException $e) {
            throw new VoucherException($e->reason, $e->userMessage(), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'bus_day' && ($sheet = self::sheet($voucher)) !== null) {
            $sheet->forceFill(['state' => BusSheet::DRAFT, 'voucher_id' => null, 'diff_paisa' => null, 'closed_at' => null, 'closed_by' => null])->save();
            Audit::record('transport.city_bus.sheet.reopened', $sheet, summary: __('city_bus.audit.reopened', ['sheet' => $sheet->auditLabel()], 'bn'), meta: ['reason' => $voucher->reversal_reason, 'voucher' => $voucher->number], business: (string) $sheet->business_id);
        }
        if ($voucher->voucher_type === 'bus_share' && ($share = self::share($voucher)) !== null && $share->stands()) {
            Sharing::mark($share, (string) $voucher->reversal_reason, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
        }
    }

    private static function sheet(Voucher $voucher): ?BusSheet
    {
        return BusSheet::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('asset')->first();
    }

    private static function share(Voucher $voucher): ?BusShare
    {
        return BusShare::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with(['asset', 'parts'])->first();
    }
}
