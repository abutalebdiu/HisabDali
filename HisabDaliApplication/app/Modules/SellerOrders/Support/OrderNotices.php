<?php

namespace App\Modules\SellerOrders\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\BanglaInput;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M15.08 Tells the seller's people about an order (types order.new and
 * order.buyer_cancelled in config hisabdali.notifications.types). The buyer
 * is told by M22 once buyers have accounts for orders (M17). A notice that
 * fails never undoes the order. Added by hand (batch 12).
 */
final class OrderNotices
{
    public static function placed(SellerOrder $order): void
    {
        self::send($order, 'order.new', 'new');
    }

    public static function cancelledByBuyer(SellerOrder $order): void
    {
        self::send($order, 'order.buyer_cancelled', 'buyer_cancelled');
    }

    private static function send(SellerOrder $order, string $type, string $key): void
    {
        $business = Business::query()->find($order->business_id);

        if ($business === null) {
            return;
        }

        $title = [];
        $body = [];

        foreach (['bn', 'en'] as $locale) {
            $total = '৳'.Money::toTaka((int) $order->total_paisa);
            $values = [
                'number' => $order->number,
                'buyer' => $order->buyer_name,
                'total' => $locale === 'bn' ? strtr($total, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : (string) BanglaInput::digits($total),
            ];
            // Render::fill reads {word} as a placeholder; typed braces must not become one.
            $title[$locale] = strtr((string) __('seller_order.notice.'.$key.'.title', $values, $locale), '{}', '()');
            $body[$locale] = strtr((string) __('seller_order.notice.'.$key.'.body', $values, $locale), '{}', '()');
        }

        try {
            Notify::send($business, null, $type,
                ['title' => $title, 'body' => $body, '_dedupe' => $type.':'.$order->getKey()],
                route('panel.seller_orders.show', $order, absolute: false));
        } catch (Throwable $e) {
            Log::warning('seller_orders.notice failed', ['type' => $type, 'business_id' => $order->business_id, 'error' => $e->getMessage()]);
        }
    }
}
