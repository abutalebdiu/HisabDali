<?php

namespace App\Modules\FurnitureOrders\Support;

use App\Models\Voucher;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * M71.01 A paper of an order for furniture is taken back, from whatever page: its bill (the
 * furniture is not delivered any more and the money stands as an advance), money that was
 * given back or kept (it stands for the customer again). Money that went back
 * to the customer already cannot be taken off a second time. Added by hand
 * (batch 42).
 */
final class FurnitureKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        // The order first, as FurnitureMoney does it: two people who take back or give back at once wait for each other in one order.
        ($order = self::order($voucher)) === null || FurnitureOrders::lock($order);
        self::paidBy($voucher)->each(fn (FurnitureOrder $o) => FurnitureOrders::lock($o));

        if ($voucher->voucher_type === 'collection'
            // As it is now, not as the page read it: somebody may have given the money back since.
            && collect((array) Voucher::query()->withoutGlobalScope('business')->lockForUpdate()->find($voucher->getKey())?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['furniture_done']))) {
            throw new VoucherException('furniture_given_back', __('furniture_orders.errors.given_back'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->party_id === null) {
            return;
        }

        if ($voucher->voucher_type === 'sale' && Str::isUuid($voucher->metaValue('furniture_order_id'))) {
            $order = FurnitureOrder::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
            $order === null || FurnitureMoney::unbilled($order);
        } elseif ($voucher->voucher_type === 'sale_return' && ($order = FurnitureOrder::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('voucher_id', $voucher->ref_voucher_id)->first()) !== null) {
            FurnitureMoney::settle(FurnitureOrders::lock($order));
        } elseif (in_array($voucher->voucher_type, ['advance_back', 'income'], true)) {
            self::free($voucher);
        } else {
            // The bill is open again: money of the order that is set against nothing pays it, else the bill (and instalments on it) asks for more than is owed.
            self::paidBy($voucher)->each(fn (FurnitureOrder $o) => FurnitureMoney::settle(FurnitureOrders::lock($o)));
        }
    }

    /** Orders whose bill this collection was set against, its own or one from the common page. @return Collection<int, FurnitureOrder> */
    private static function paidBy(Voucher $voucher): Collection
    {
        $bills = $voucher->voucher_type !== 'collection' ? [] : array_filter(array_map(fn ($a) => (string) ($a['voucher_id'] ?? ''), (array) $voucher->metaValue('allocations', [])), Str::isUuid(...));

        return $bills === [] ? collect() : FurnitureOrder::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereIn('voucher_id', $bills)->orderBy('id')->get();
    }

    /** The order this paper belongs to, or null. */
    private static function order(Voucher $voucher): ?FurnitureOrder
    {
        $of = fn () => FurnitureOrder::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id);

        return match ($voucher->voucher_type) {
            'sale', 'collection', 'advance_back' => Str::isUuid($id = $voucher->metaValue('furniture_order_id')) ? $of()->find($id) : null,
            'sale_return' => $voucher->ref_voucher_id === null ? null : $of()->where('voucher_id', $voucher->ref_voucher_id)->first(),
            'income' => $voucher->operation_id === null ? null : $of()->find($voucher->operation_id),
            default => null,
        };
    }

    /** Money that was set against this paper is free again. */
    private static function free(Voucher $voucher): void
    {
        $paid = Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('party_id', $voucher->party_id)->where('voucher_type', 'collection')->where('status', Voucher::POSTED)
            // Money of an order, or of the common page that was given back or kept from an order.
            ->where(function ($q) use ($voucher) {
                $id = (string) $voucher->getKey();
                $q->where(fn ($w) => $w->whereRaw("meta->>'furniture_order_id' IS NOT NULL")->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => $id]])]));

                foreach (['kept', 'given_back'] as $how) {
                    $q->orWhereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => $id, 'furniture_done' => $how]])]);
                }
            })->orderBy('id')->lockForUpdate()->get();

        foreach ($paid as $row) {
            $meta = (array) $row->meta;
            $meta['allocations'] = array_values(array_filter((array) $meta['allocations'], fn ($a) => (string) ($a['voucher_id'] ?? '') !== (string) $voucher->getKey()));
            $row->forceFill(['meta' => $meta])->save();
        }

        // A bill that was open in the meantime takes it.
        $id = $paid->first()?->metaValue('furniture_order_id');
        $order = Str::isUuid($id) ? FurnitureOrder::query()->withoutGlobalScope('business')->find($id) : null;
        $order === null || FurnitureMoney::settle(FurnitureOrders::lock($order));
    }
}
