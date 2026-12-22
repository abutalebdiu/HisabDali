<?php

namespace App\Modules\SellerOrders\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\OrderMessages\Support\BuyerChoices;
use App\Modules\OrderMessages\Support\OrderEvents;
use App\Modules\OrderMessages\Support\OrderMessageSettings;
use App\Modules\OrderMessages\Support\OrderSmsSender;
use App\Modules\OrderMessages\Support\OrderTexts;
use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M15.08 Tells the seller's people about an order (types order.new and
 * order.* in config hisabdali.notifications.types) and the buyer about what
 * the seller did (order.for_buyer, batch 13). What is told how, and the
 * words, are the admin's (App\Modules\OrderMessages, M22.04, batch 15). A
 * notice that fails never undoes the order. Added by hand (batch 12).
 */
final class OrderNotices
{
    public static function placed(SellerOrder $order): void
    {
        self::send($order, 'order.new', 'new');
        // M22.04 (batch 15): the buyer too, by SMS where it is on.
        self::toBuyer($order, 'placed');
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

    /** The payment provider sent the seller the money of an order paid online (M18.04). */
    public static function moneySent(SellerOrder $order): void
    {
        self::send($order, 'order.money_sent', 'money_sent');
    }

    /** The buyer's answer to another weight or price (M17.08); null = none in time. */
    public static function changeAnswered(SellerOrder $order, string $changeId, ?bool $yes): void
    {
        self::send($order, 'order.change_answered', 'change_'.match ($yes) {
            true => 'yes', false => 'no', null => 'silent'
        }, $changeId);
    }

    /**
     * The buyer: in the app and by push when they have an account, by SMS
     * where HisabDali or the seller switched it on (M22.04, OrderEvents says
     * which event a key belongs to). A visitor hears by SMS only, else looks
     * with the number and the mobile.
     *
     * @param  string  $key  lang seller_order.buyer_notice.<key>
     * @param  string  $subject  what makes it another notice of the same kind
     * @param  array<string, mixed>  $values
     */
    public static function toBuyer(SellerOrder $order, string $key, string $subject = '', array $values = []): void
    {
        // A copy, so that the caller's order is left as it was.
        $order = $order->withoutRelations()->load(['shopOrder', 'business', 'buyer']);
        $event = OrderEvents::eventOf(OrderEvents::BUYER, $key);

        try {
            self::inApp($order, $event, $key, $subject, $values);
        } catch (Throwable $e) {
            Log::warning('seller_orders.notice failed', ['type' => 'order.for_buyer', 'business_id' => $order->business_id, 'error' => $e->getMessage()]);
        }

        self::sms($order, $key, $subject, $values);
    }

    /** Only the SMS of a notice, for a module that tells it in the app itself (complaints, M20.01). @param array<string, mixed> $values */
    public static function sms(SellerOrder $order, string $key, string $subject = '', array $values = []): void
    {
        $event = OrderEvents::eventOf(OrderEvents::BUYER, $key);

        if ($event === null) {
            return;
        }

        try {
            $order->loadMissing(['business', 'buyer']);
            $locale = $order->buyer?->locale === 'en' ? 'en' : 'bn';
            OrderSmsSender::queue($order, $event, $key, $subject, $values + OrderTexts::values($order, $locale), $locale);
        } catch (Throwable $e) {
            Log::warning('seller_orders.sms failed', ['notice' => $key, 'business_id' => $order->business_id, 'error' => $e->getMessage()]);
        }
    }

    private static function inApp(SellerOrder $order, ?string $event, string $key, string $subject, array $values): void
    {
        if ($order->buyer_user_id === null || $order->shopOrder === null
            || ($event !== null && (! OrderMessageSettings::on(OrderEvents::BUYER, $event, 'app') || ! BuyerChoices::mayTell($order, $event, bySms: false)))) {
            return;
        }

        $texts = self::texts(OrderEvents::BUYER, $order, $key, $values);

        if ($texts !== null) {
            Notify::send(null, [(string) $order->buyer_user_id], 'order.for_buyer', $texts + [
                '_dedupe' => 'order.for_buyer:'.$order->getKey().':'.$key.$subject,
                '_no_push' => $event !== null && ! OrderMessageSettings::on(OrderEvents::BUYER, $event, 'push'),
            ], route('shop.order', $order->shopOrder->number, absolute: false));
        }
    }

    private static function send(SellerOrder $order, string $type, string $key, string $subject = ''): void
    {
        $business = Business::query()->find($order->business_id);

        if ($business === null) {
            return;
        }

        try {
            $texts = self::texts(OrderEvents::SELLER, $order, $key);
            $event = OrderEvents::eventOf(OrderEvents::SELLER, $key);

            if ($texts !== null) {
                Notify::send($business, null, $type, $texts + [
                    '_dedupe' => mb_substr($type.':'.$order->getKey().$subject, 0, 80),
                    '_no_push' => $event !== null && ! OrderMessageSettings::on(OrderEvents::SELLER, $event, 'push'),
                ], route('panel.seller_orders.show', $order, absolute: false));
            }
        } catch (Throwable $e) {
            Log::warning('seller_orders.notice failed', ['type' => $type, 'business_id' => $order->business_id, 'error' => $e->getMessage()]);
        }
    }

    /** Title and words in both languages; null when nothing is written for this notice. @return array<string, array<string, string>>|null */
    private static function texts(string $side, SellerOrder $order, string $key, array $values = []): ?array
    {
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            $fill = $values + OrderTexts::values($order, $locale);

            foreach (['title', 'body'] as $part) {
                $text = OrderTexts::make($side, $key, $part, $locale, $fill);

                if ($text === null) {
                    return null;
                }

                // Render::fill reads {word} as a place to fill; typed braces must not become one.
                $texts[$part][$locale] = strtr($text, '{}', '()');
            }
        }

        return $texts;
    }
}
