<?php

namespace App\Modules\OrderMessages\Support;

use App\Models\User;
use App\Modules\OrderMessages\Models\OrderMessageStop;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ShopOrders\Models\ShopOrder;
use Illuminate\Support\Facades\DB;

/**
 * M22.04 What a buyer does not want to hear: with an account, by event, in
 * the app and by SMS alike; a visitor, all SMS about one order. Events that
 * are a must (OrderEvents) are never stopped. Added by hand (batch 15).
 */
final class BuyerChoices
{
    /** @return list<string> */
    public static function stoppedBy(User|string $user): array
    {
        return OrderMessageStop::query()->where('user_id', $user instanceof User ? $user->getKey() : $user)->pluck('event')->all();
    }

    /** @param list<string> $wanted the events left on */
    public static function save(User $user, array $wanted): void
    {
        $stop = array_values(array_diff(OrderEvents::optional(), $wanted));

        DB::transaction(function () use ($user, $stop) {
            OrderMessageStop::query()->where('user_id', $user->getKey())->whereNotIn('event', $stop)->delete();

            foreach (array_diff($stop, self::stoppedBy($user)) as $event) {
                (new OrderMessageStop)->forceFill(['user_id' => $user->getKey(), 'event' => $event])->save();
            }
        });
    }

    public static function smsStopped(ShopOrder|string $order): bool
    {
        return OrderMessageStop::query()->where('shop_order_id', $order instanceof ShopOrder ? $order->getKey() : $order)->exists();
    }

    public static function setSms(ShopOrder $order, bool $wanted): void
    {
        $wanted ? OrderMessageStop::query()->where('shop_order_id', $order->getKey())->delete()
            : (self::smsStopped($order) ?: (new OrderMessageStop)->forceFill(['shop_order_id' => $order->getKey(), 'event' => OrderMessageStop::ALL])->save());
    }

    public static function mayTell(SellerOrder $order, string $event, bool $bySms): bool
    {
        return OrderEvents::isMust($event)
            || (! ($order->buyer_user_id !== null && in_array($event, self::stoppedBy((string) $order->buyer_user_id), true))
                && ! ($bySms && $order->shop_order_id !== null && self::smsStopped((string) $order->shop_order_id)));
    }
}
