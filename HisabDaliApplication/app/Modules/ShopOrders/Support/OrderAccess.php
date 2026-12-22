<?php

namespace App\Modules\ShopOrders\Support;

use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ShopOrders\Models\ShopOrder;
use Illuminate\Support\Facades\Auth;

/**
 * Whose order it is: the signed-in buyer who placed it, or the browser it
 * was placed in (a visitor without an account; the session keeps the last
 * few). Anyone else can only look at its steps with the number and the
 * mobile (shop.order_status). Added by hand (batch 13).
 */
final class OrderAccess
{
    private const SESSION = 'shop.orders';

    private const KEEP = 20;

    /** This browser placed it. */
    public static function remember(ShopOrder $order): void
    {
        session()->put(self::SESSION, array_slice(array_unique([(string) $order->getKey(), ...(array) session(self::SESSION, [])]), 0, self::KEEP));
    }

    public static function may(ShopOrder $order): bool
    {
        $userId = Auth::guard('web')->id();

        return ($userId !== null && (string) $order->buyer_user_id === (string) $userId)
            || ($order->buyer_user_id === null && in_array((string) $order->getKey(), (array) session(self::SESSION, []), true));
    }

    /** The order of this visitor by its number, or 404: a stranger's order and one that is not there look the same. */
    public static function find(string $number): ShopOrder
    {
        $order = ShopOrder::query()->where('number', $number)->with(['parts.lines.unit', 'parts.steps', 'parts.business'])->first();
        abort_if($order === null || ! self::may($order), 404);

        return $order;
    }

    /** One seller's part of an order of this visitor, or 404. */
    public static function part(string $number, string $partNumber): SellerOrder
    {
        $part = self::find($number)->parts->firstWhere('number', $partNumber);
        abort_if($part === null, 404);

        return $part;
    }
}
