<?php

namespace App\Modules\SiteDeliveries\Support;

use App\Models\Voucher;
use App\Modules\SiteDeliveries\Models\SiteDelivery;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M64.03 A paper of a delivery is taken back from another page. The sale of
 * goods that are on a delivery, and the purchase of a straight one, are undone
 * on the page of the delivery, all together: elsewhere that is refused. The
 * hire may be taken back anywhere; the delivery then has no hire. Added by
 * hand (batch 38).
 */
final class DeliveryKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (Deliveries::$undoing || ! in_array($voucher->voucher_type, ['sale', 'purchase'], true)) {
            return;
        }

        $delivery = SiteDelivery::query()->withoutGlobalScope('business')->where($voucher->voucher_type === 'sale' ? 'sale_voucher_id' : 'purchase_voucher_id', $voucher->getKey())->where('state', '!=', SiteDelivery::CANCELLED)->with('challan')->first();

        if ($delivery !== null) {
            throw new VoucherException('site_delivery', __('site_deliveries.errors.keep', ['number' => $delivery->challan->number]), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $column = match ($voucher->voucher_type) {
            'expense' => 'hire_voucher_id',
            'sale' => 'hire_sale_id',
            default => null,
        };

        if ($column !== null && $voucher->metaValue('site_hire') !== null) {
            SiteDelivery::query()->withoutGlobalScope('business')->where($column, $voucher->getKey())->update([$column => null]);
        }
    }
}
