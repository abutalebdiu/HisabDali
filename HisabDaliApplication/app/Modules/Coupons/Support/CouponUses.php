<?php

namespace App\Modules\Coupons\Support;

use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Coupons\Models\Coupon;
use App\Modules\Coupons\Models\CouponUse;
use App\Modules\OrderReturns\Models\OrderReturn;
use App\Modules\OrderReturns\Models\OrderReturnLine;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M21.01 Who used which coupon: the only writer of coupon_uses. A use is
 * taken with the order, under the coupon's lock, so the last one is never
 * given twice; an order called off or brought back frees it. When the buyer
 * has the goods, HisabDali owes the seller what its own coupon took off
 * (SellerLedger), and takes it back for goods that are returned. Added by
 * hand (batch 18).
 */
final class CouponUses
{
    /**
     * May this buyer use it now? Without a mobile (a guest's bag) only what is known; the checkout asks again with it.
     *
     * @throws CouponException
     */
    public static function mustBeGood(Coupon $coupon, ?string $userId, ?string $mobile): void
    {
        $state = $coupon->stateNow();

        if ($state !== 'running' || ! Coupons::on($coupon->isPlatform())) {
            throw new CouponException(match ($state) {
                'waiting' => 'not_yet', 'over' => 'over', default => 'stopped',
            }, ['date' => Display::date($state === 'waiting' ? $coupon->starts_on : $coupon->ends_on)]);
        }

        if ($coupon->max_uses !== null && self::count($coupon) >= $coupon->max_uses) {
            throw new CouponException('used_up');
        }

        if ($coupon->isPlatform() && self::budgetLeft($coupon) < 1) {
            throw new CouponException('used_up');
        }

        if ($userId === null && $mobile === null) {
            return;
        }

        if (self::orders(self::by(self::live($coupon), $userId, $mobile)) >= $coupon->per_buyer) {
            throw new CouponException('used_already', ['max' => Display::number($coupon->per_buyer)]);
        }

        if ($coupon->first_order && self::by(SellerOrder::query()->withoutGlobalScope('business')->whereNotIn('state', SellerOrder::LOST)
            ->when($coupon->business_id, fn ($q) => $q->where('business_id', $coupon->business_id)), $userId, $mobile, 'buyer_user_id', 'buyer_mobile')->exists()) {
            throw new CouponException($coupon->isPlatform() ? 'first_only' : 'first_only_shop');
        }
    }

    /** How many orders of buyers used it; several shops in one order are one use. */
    public static function count(Coupon $coupon): int
    {
        return self::orders(self::live($coupon));
    }

    /** What HisabDali's coupon may still cost, paisa: goods on their way count as if they arrive. */
    public static function budgetLeft(Coupon $coupon): int
    {
        return max(0, (int) $coupon->budget_paisa - (int) self::live($coupon)->sum(DB::raw("CASE WHEN state = 'given' THEN given_paisa - back_paisa ELSE off_paisa END")));
    }

    /**
     * Still good for this buyer, held until the order is made.
     *
     * @internal only the checkout, inside its transaction
     *
     * @param  Collection<string, Coupon>  $coupons  by id
     * @param  array<string, int>  $off  coupon id => what it takes off now
     *
     * @throws CouponException
     */
    public static function take(Collection $coupons, array $off, ?string $userId, string $mobile): void
    {
        if ($coupons->isEmpty()) {
            return;
        }

        foreach (Coupon::query()->whereKey($coupons->keys()->all())->orderBy('id')->lockForUpdate()->get() as $coupon) {
            self::mustBeGood($coupon, $userId, $mobile);

            if ($coupon->isPlatform() && self::budgetLeft($coupon) < ($off[(string) $coupon->getKey()] ?? 0)) {
                throw new CouponException('used_up');
            }
        }
    }

    /** The order that used it is there. @internal only the checkout, after take() in the same transaction */
    public static function used(Coupon $coupon, int $off, SellerOrder $order): void
    {
        $order->forceFill(['coupon_id' => $coupon->getKey(), 'coupon_code' => $coupon->code])->save();
        (new CouponUse)->forceFill([
            'coupon_id' => $coupon->getKey(), 'business_id' => $order->business_id, 'seller_order_id' => $order->getKey(), 'shop_order_id' => $order->shop_order_id,
            'user_id' => $order->buyer_user_id, 'mobile' => $order->buyer_mobile, 'paid_by' => $coupon->isPlatform() ? CouponUse::PLATFORM : CouponUse::SELLER, 'off_paisa' => $off,
        ])->save();
    }

    /** The order was called off or came back. Inside the step's own transaction, under the order's lock. */
    public static function follow(SellerOrder $order): void
    {
        if ($order->coupon_id !== null && $order->isLost()) {
            CouponUse::query()->where('seller_order_id', $order->getKey())->update(['state' => CouponUse::BACK, 'updated_at' => now()]);
        }
    }

    /** The buyer has the goods and the figures are final. After SellerLedger::sold(), in the same transaction. */
    public static function sold(SellerOrder $order): void
    {
        $use = $order->coupon_id === null ? null : CouponUse::query()->where('seller_order_id', $order->getKey())->lockForUpdate()->first();

        if ($use === null || $use->state !== CouponUse::KEPT) {
            return;
        }

        $off = self::offOf($order->takenLines());
        $use->forceFill(['state' => CouponUse::GIVEN, 'given_paisa' => $off])->save();

        if ($use->paid_by === CouponUse::PLATFORM) {
            SellerLedger::coupon($order, $off, (string) $order->coupon_code);
        }
    }

    /** Some of its goods came back: that part of HisabDali's coupon as well. After SellerLedger::returned(). */
    public static function returned(SellerOrder $order, OrderReturn $return): void
    {
        $use = $order->coupon_id === null ? null : CouponUse::query()->where('seller_order_id', $order->getKey())->lockForUpdate()->first();

        if ($use === null || $use->state !== CouponUse::GIVEN) {
            return;
        }

        $came = OrderReturnLine::query()->withoutGlobalScope('business')->whereIn('order_return_id', OrderReturn::query()->withoutGlobalScope('business')->select('id')
            ->where('seller_order_id', $order->getKey())->where('state', OrderReturn::DONE))->get()->groupBy('seller_order_line_id')
            ->map(fn (Collection $rows) => $rows->sum(fn ($r) => Num::parse((string) $r->qty, Num::QTY)));
        $back = 0;

        foreach ($order->takenLines() as $line) {
            $qty = Num::parse((string) $line->qty, Num::QTY);
            $out = min($qty, (int) ($came[(string) $line->getKey()] ?? 0));
            $off = self::offOf(collect([$line]));
            $back += $out === $qty ? $off : ($qty < 1 ? 0 : intdiv($off * $out, $qty));
        }

        $more = min($back, $use->given_paisa) - $use->back_paisa;

        if ($more < 1) {
            return;
        }

        $use->forceFill(['back_paisa' => $use->back_paisa + $more])->save();

        if ($use->paid_by === CouponUse::PLATFORM) {
            SellerLedger::couponBack($order, $return, $more, (string) $order->coupon_code);
        }
    }

    /** What the coupon took off these order lines, by their quantity now. @param iterable<\App\Modules\SellerOrders\Models\SellerOrderLine> $lines */
    public static function offOf(iterable $lines): int
    {
        $off = 0;

        foreach ($lines as $line) {
            $off += $line->coupon_off_paisa > 0 ? Num::mulDiv((int) $line->rate_paisa + (int) $line->coupon_off_paisa, Num::parse((string) $line->qty, Num::QTY), 1000) - (int) $line->amount_paisa : 0;
        }

        return max(0, $off);
    }

    /** The account goes: the use stays counted, without the person. */
    public static function forget(string $userId): void
    {
        CouponUse::query()->where('user_id', $userId)->update(['user_id' => null, 'mobile' => null]);
    }

    private static function live(Coupon $coupon): Builder
    {
        return CouponUse::query()->where('coupon_id', $coupon->getKey())->where('state', '!=', CouponUse::BACK);
    }

    private static function orders(Builder $uses): int
    {
        return (int) $uses->toBase()->selectRaw('count(distinct coalesce(shop_order_id, seller_order_id)) as n')->value('n');
    }

    private static function by(Builder $query, ?string $userId, ?string $mobile, string $user = 'user_id', string $number = 'mobile'): Builder
    {
        return $query->where(fn ($q) => $q->when($userId, fn ($w) => $w->orWhere($user, $userId))->when($mobile, fn ($w) => $w->orWhere($number, $mobile)));
    }
}
