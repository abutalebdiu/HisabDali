<?php

namespace App\Modules\Vouchers\Support;

use App\Models\Voucher;

/**
 * M13.12 A module that has to know of every voucher the moment it is written,
 * whatever page, phone or service wrote it (which phones by IMEI went out with
 * a sale, M63.01). Named in vouchers.watchers and told in the same
 * transaction, after stock and books; the voucher carries its relations lines
 * and movements. A VoucherException refuses the whole voucher. A watcher looks
 * at vouchers of its own only and is quick to say no. When a voucher is taken
 * back, VoucherKeeper is asked. Added by hand (batch 38).
 */
interface VoucherWatcher
{
    /** @param string $origin web, pos, app, system … (Voucher::ORIGINS) @param string $channel Posting::ONLINE, SYNC … */
    public static function created(Voucher $voucher, string $origin, string $channel): void;
}
