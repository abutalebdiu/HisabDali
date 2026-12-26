<?php

namespace App\Modules\UsedPhones\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\VoucherWatcher;

/**
 * M63.04 Vouchers of used phones, from whatever page. One part of an exchange
 * is not taken back alone; the buying of a phone that is sold already is not
 * taken back; a phone that went out leaves the lists people sell from and is
 * there again when it comes back. Added by hand (batch 38).
 */
final class UsedKeeper implements VoucherKeeper, VoucherWatcher
{
    /** Vouchers that move goods. */
    private const GOODS = ['purchase', 'purchase_return', 'sale', 'sale_return'];

    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        // The price of a buying put right on the common page: the new purchase takes the place of the old one, which goes next.
        if ($voucher->voucher_type === 'purchase' && ($old = $voucher->metaValue('corrects_voucher_id')) !== null) {
            UsedPhone::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('voucher_id', $old)->where('came', 'bought')->update(['voucher_id' => $voucher->getKey()]);
        }

        self::goods($voucher);
    }

    public static function beforeReverse(Voucher $voucher): void
    {
        if (Exchanges::holding($voucher) !== null) {
            throw new VoucherException('used_phone_exchange', __('used_phones.errors.part_of_exchange'), ['field' => 'reason']);
        }

        if ($voucher->voucher_type === 'purchase' && ($phone = self::bought($voucher)) !== null && $phone->item->stockQty() <= 0) {
            throw new VoucherException('used_phone_sold', __('used_phones.errors.sold_already'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        self::goods($voucher);

        // Bought by mistake: nothing of the person has to be kept any more.
        if ($voucher->voucher_type === 'purchase' && ($paper = self::bought($voucher)?->paper) !== null) {
            SellerPapers::clear($paper, 'undone');
        }
    }

    private static function bought(Voucher $voucher): ?UsedPhone
    {
        return UsedPhone::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with(['item', 'paper'])->first();
    }

    private static function goods(Voucher $voucher): void
    {
        if (in_array($voucher->voucher_type, self::GOODS, true)) {
            UsedBook::follow((string) $voucher->business_id, VoucherLine::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereNotNull('item_id')->pluck('item_id')->map(fn ($id) => (string) $id)->all());
        }
    }
}
