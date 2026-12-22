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
 * order.* in config hisabdali.notifications.types) and the buyer about what
 * the seller did (order.for_buyer, batch 13). A notice that fails never
 * undoes the order. Added by hand (batch 12).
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

    public static function buyerGot(SellerOrder $order): void
    {
        self::send($order, 'order.buyer_got', 'buyer_got');
    }

    /** Called off because its time was over (M17.07): both sides hear of it. */
    public static function cancelledBySystem(SellerOrder $order): void
    {
        self::send($order, 'order.timed_out', 'timed_out');
        self::toBuyer($order, 'cancelled');
    }

    /** Not answered, not ready or not delivered in time; once for each state it is late in (M17.07). */
    public static function late(SellerOrder $order): void
    {
        self::send($order, 'order.late', 'late.'.$order->state, $order->state);
    }

    /** A buyer asked to send something back, or took that back (M17.04). */
    public static function returnAsked(SellerOrder $order, string $returnId, bool $takenBack = false): void
    {
        self::send($order, 'order.return_asked', $takenBack ? 'return_withdrawn' : 'return_asked', $returnId.($takenBack ? '-x' : ''));
    }

    /** The buyer's answer to another weight or price (M17.08); null = none in time. */
    public static function changeAnswered(SellerOrder $order, string $changeId, ?bool $yes): void
    {
        self::send($order, 'order.change_answered', 'change_'.match ($yes) {
            true => 'yes', false => 'no', null => 'silent'
        }, $changeId);
    }

    /**
     * The buyer, when they have an account: in the app only; SMS and the
     * rest come with M22.04. A visitor looks with the number and the mobile.
     *
     * @param  string  $key  lang seller_order.buyer_notice.<key>
     */
    public static function toBuyer(SellerOrder $order, string $key, string $subject = '', array $values = []): void
    {
        $order->loadMissing(['shopOrder', 'business']);

        if ($order->buyer_user_id === null || $order->shopOrder === null) {
            return;
        }

        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            $fill = ['number' => $order->number, 'seller' => (string) $order->business?->name, 'reason' => (string) $order->close_reason] + $values;
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('seller_order.buyer_notice.'.$key.'.'.$part, $fill, $locale), '{}', '()');
            }
        }

        try {
            Notify::send(null, [(string) $order->buyer_user_id], 'order.for_buyer',
                $texts + ['_dedupe' => 'order.for_buyer:'.$order->getKey().':'.$key.$subject], route('shop.order', $order->shopOrder->number, absolute: false));
        } catch (Throwable $e) {
            Log::warning('seller_orders.notice failed', ['type' => 'order.for_buyer', 'business_id' => $order->business_id, 'error' => $e->getMessage()]);
        }
    }

    private static function send(SellerOrder $order, string $type, string $key, string $subject = ''): void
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
                ['title' => $title, 'body' => $body, '_dedupe' => mb_substr($type.':'.$order->getKey().$subject, 0, 80)],
                route('panel.seller_orders.show', $order, absolute: false));
        } catch (Throwable $e) {
            Log::warning('seller_orders.notice failed', ['type' => $type, 'business_id' => $order->business_id, 'error' => $e->getMessage()]);
        }
    }
}
