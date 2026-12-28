<?php

namespace App\Modules\MfsEntries\Support;

use App\Models\Voucher;
use App\Modules\MfsDays\Support\Days;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Support\Display;
use Carbon\Carbon;

/** M65.02 The voucher of an entry is taken back, from whatever page: the entry counts no more. On a day that is matched already that is refused until the day is opened again, for commission received and balance bought (M65.03, M65.04) as well. Added by hand (batch 39). */
final class EntryKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, ['mfs_entry', 'mfs_commission', 'recharge_load'], true)) {
            return;
        }

        Drawer::of((string) $voucher->business_id, lock: true);
        $day = Carbon::parse($voucher->voucher_date)->toDateString();
        Days::closedFrom((string) $voucher->business_id, $day) && throw new VoucherException('mfs_day_closed', __('mfs_entries.errors.day_closed', ['day' => Display::date(Carbon::parse($day))]), ['field' => 'reason']);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'mfs_entry' && MfsEntry::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereNull('undone_at')->update(['undone_at' => now(), 'updated_at' => now()]);
    }
}
