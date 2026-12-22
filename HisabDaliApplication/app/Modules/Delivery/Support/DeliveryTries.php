<?php

namespace App\Modules\Delivery\Support;

use App\Models\Business;
use App\Modules\Delivery\Models\DeliveryTry;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\OrderNotices;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\Settings\ShopRules;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M19.02 The goods were brought but could not be given: why, and the day the
 * seller comes again. The order stays on the way; after the admin's number
 * of times (shop.delivery_tries) only "the goods came back" is left. The
 * only place that writes delivery_tries. Added by hand (batch 14).
 */
final class DeliveryTries
{
    /** @return Collection<int, DeliveryTry> the first one first */
    public static function of(SellerOrder $order): Collection
    {
        return DeliveryTry::withoutGlobalScope('business')->where('seller_order_id', $order->getKey())->with('user')->orderBy('try_no')->get();
    }

    /** How often the seller may still go, the time now included. */
    public static function left(SellerOrder $order, ?Collection $tries = null): int
    {
        return max(0, (int) ShopRules::get('delivery_tries') - ($tries ?? self::of($order))->count());
    }

    /**
     * @param  string|null  $nextOn  Y-m-d; needed unless this was the last time
     *
     * @throws SellerOrderException state, tries_over, next_on
     */
    public static function record(Business $business, SellerOrder $order, string $reason, ?string $note, ?string $nextOn, ?string $userId): DeliveryTry
    {
        return DB::transaction(function () use ($business, $order, $reason, $note, $nextOn, $userId) {
            $row = SellerOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($row->state !== SellerOrder::HANDED_OVER) {
                throw new SellerOrderException(SellerOrderException::STATE, ['number' => $row->number, 'state' => $row->stateLabel()]);
            }

            $left = self::left($row);

            if ($left === 0) {
                throw new SellerOrderException('tries_over', ['max' => Display::number((int) ShopRules::get('delivery_tries'))]);
            }

            $last = $left === 1;

            if (! $last && $nextOn === null) {
                throw new SellerOrderException('next_on', [], 'next_on');
            }

            $try = new DeliveryTry;
            $try->forceFill([
                'business_id' => $business->getKey(),
                'seller_order_id' => $row->getKey(),
                'try_no' => (int) ShopRules::get('delivery_tries') - $left + 1,
                'reason' => $reason,
                'note' => mb_substr(trim((string) $note), 0, 300) ?: null,
                'next_on' => $last ? null : $nextOn,
                'user_id' => $userId,
                'tried_at' => now(),
            ])->save();

            Audit::record('commerce.seller.order.not_given', $row,
                summary: __('delivery.audit.not_given', ['number' => $row->number], 'bn'),
                meta: array_filter(['reason' => $reason, 'note' => $try->note, 'next_on' => $try->next_on?->toDateString()]), business: $business);
            DB::afterCommit(fn () => OrderNotices::toBuyer($row, $last ? 'not_given_last' : 'not_given', (string) $try->try_no,
                ['day' => $try->next_on === null ? '' : Display::digits(Carbon::parse($try->next_on)->format('d-m-Y'))]));

            return $try;
        });
    }
}
