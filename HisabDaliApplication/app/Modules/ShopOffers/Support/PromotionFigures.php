<?php

namespace App\Modules\ShopOffers\Support;

use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Support\Facades\DB;

/**
 * M21 What offers and coupons brought and cost, from orders whose goods the
 * buyers have, less what came back later is not counted out: a return is in
 * the returns report. Reads only. Added by hand (batch 18).
 */
final class PromotionFigures
{
    /**
     * @param  list<string>  $offerIds
     * @return array<string, array{orders: int, sold_paisa: int, off_paisa: int}> by offer
     */
    public static function offers(array $offerIds): array
    {
        return $offerIds === [] ? [] : DB::table('seller_order_lines as l')->join('seller_orders as o', 'o.id', '=', 'l.seller_order_id')
            ->whereIn('l.shop_offer_id', $offerIds)->whereIn('o.state', SellerOrder::SOLD)->where('l.qty', '>', 0)->groupBy('l.shop_offer_id')
            // The offer's part only: what a coupon took off beside it is the coupon's.
            ->selectRaw('l.shop_offer_id as id, count(distinct o.id) as orders, sum(l.amount_paisa) as sold, sum(round((l.before_paisa - l.rate_paisa - l.coupon_off_paisa) * l.qty)) as off')
            ->get()->mapWithKeys(fn (object $r) => [(string) $r->id => self::row($r)])->all();
    }

    /**
     * @param  list<string>  $couponIds
     * @return array<string, array{orders: int, sold_paisa: int, off_paisa: int, open: int}> by coupon; open: orders under way
     */
    public static function coupons(array $couponIds): array
    {
        return $couponIds === [] ? [] : DB::table('coupon_uses as u')->join('seller_orders as o', 'o.id', '=', 'u.seller_order_id')->whereIn('u.coupon_id', $couponIds)->groupBy('u.coupon_id')
            ->selectRaw("u.coupon_id as id, count(*) filter (where u.state = 'given') as orders, count(*) filter (where u.state = 'kept') as open, coalesce(sum(o.items_paisa) filter (where u.state = 'given'), 0) as sold, coalesce(sum(u.given_paisa - u.back_paisa), 0) as off")
            ->get()->mapWithKeys(fn (object $r) => [(string) $r->id => self::row($r) + ['open' => (int) $r->open]])->all();
    }

    /** @return array{orders: int, sold_paisa: int, off_paisa: int} */
    private static function row(object $r): array
    {
        return ['orders' => (int) $r->orders, 'sold_paisa' => (int) $r->sold, 'off_paisa' => (int) $r->off];
    }
}
