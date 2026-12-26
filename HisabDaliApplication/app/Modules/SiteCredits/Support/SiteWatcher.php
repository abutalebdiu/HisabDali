<?php

namespace App\Modules\SiteCredits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherWatcher;

/**
 * M64.02 A sale that names a site is tied to it the moment it is written, from
 * the page of the site or the common sale form; a sale that is put right goes
 * to the site of the old one. After the limit of the customer comes the
 * site's own: over it the sale is refused, unless whoever may (site.manage)
 * said so with a word. Added by hand (batch 38).
 */
final class SiteWatcher implements VoucherWatcher
{
    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        if ($voucher->voucher_type !== 'sale' || ($id = $voucher->metaValue('site_id')) === null) {
            return;
        }

        $b = Business::query()->findOrFail($voucher->business_id);

        try {
            $site = Sites::lock($b, is_string($id) ? $id : null);
            (string) $site->party_id === (string) $voucher->party_id || throw new SiteException('other_party', ['name' => $site->name], 'site_id');
            $site->isOpen() || throw new SiteException('closed', ['name' => $site->name], 'site_id');
            SiteSales::link($b, $site, $voucher, $voucher->created_by === null ? null : (string) $voucher->created_by, is_string($key = $voucher->metaValue('site_key')) ? $key : null);

            // A bill made without internet is kept, as with the limit of the customer.
            if ($site->limit_paisa !== null && (int) $voucher->total_paisa > (int) $voucher->paid_paisa && $channel !== Posting::SYNC && blank($voucher->metaValue('site_over'))) {
                $left = SiteBook::figures($b, collect([$site]))[(string) $site->getKey()]['left'];
                $left <= $site->limit_paisa || throw new SiteException('limit', ['name' => $site->name, 'limit' => Money::show($site->limit_paisa), 'left' => Money::show($left)], 'over');
            }
        } catch (SiteException $e) {
            throw new VoucherException('site_'.$e->reason, $e->userMessage(), ['field' => $e->field]);
        }
    }
}
