<?php

namespace App\Modules\OrderMessages\Support;

use App\Modules\SellerOrders\Models\SellerOrder;

/**
 * M22.04 Everything about an online order that somebody is told: the one
 * list of events, with the notices that belong to each (the keys
 * OrderNotices is called with). The admin switches events; the words belong
 * to a notice. Added by hand (batch 15).
 *
 * must = a buyer cannot switch it off: it is about their money, or asks
 * them something. Events of the seller are always shown in the app; only
 * the push can be switched off, and there is no SMS.
 */
final class OrderEvents
{
    public const BUYER = 'buyer';

    public const SELLER = 'seller';

    /** event => notices, must, and whether it starts shown in the app. */
    public const OF_BUYER = [
        // Off in the app at the start: the buyer has just read it on the thank-you page.
        'placed' => ['keys' => ['placed'], 'must' => false, 'app' => false],
        'accepted' => ['keys' => ['accepted'], 'must' => false, 'app' => true],
        'ready' => ['keys' => ['ready'], 'must' => false, 'app' => true],
        'pickup' => ['keys' => ['fetch_soon', 'kept_longer'], 'must' => false, 'app' => true],
        'sent' => ['keys' => ['handed_over'], 'must' => false, 'app' => true],
        'delivered' => ['keys' => ['delivered'], 'must' => false, 'app' => true],
        'not_given' => ['keys' => ['not_given', 'not_given_last', 'came_back'], 'must' => false, 'app' => true],
        'called_off' => ['keys' => ['refused', 'cancelled'], 'must' => true, 'app' => true],
        'changed' => ['keys' => ['change_asked', 'change_withdrawn', 'changed'], 'must' => true, 'app' => true],
        'returned' => ['keys' => ['return_agreed', 'return_refused', 'return_done'], 'must' => true, 'app' => true],
        'paid_online' => ['keys' => ['paid_online'], 'must' => true, 'app' => true],
        'refund_due' => ['keys' => ['refund_due'], 'must' => true, 'app' => true],
        'refunded' => ['keys' => ['refunded'], 'must' => true, 'app' => true],
        // In the app the Complaints module tells it itself, with its own words.
        'complaint' => ['keys' => ['complaint_answered', 'dispute_news'], 'must' => true, 'app' => false, 'sms_only' => true],
    ];

    public const OF_SELLER = [
        'new' => ['keys' => ['new']],
        'buyer_cancelled' => ['keys' => ['buyer_cancelled']],
        'buyer_got' => ['keys' => ['buyer_got']],
        'late' => ['keys' => ['late.new', 'late.accepted', 'late.handed_over']],
        'timed_out' => ['keys' => ['timed_out']],
        'return' => ['keys' => ['return_asked', 'return_withdrawn']],
        'change' => ['keys' => ['change_yes', 'change_no', 'change_silent']],
        'money_sent' => ['keys' => ['money_sent']],
    ];

    /** States of the order an SMS still makes sense in; it may have waited for the morning. Left out = always. */
    private const WHILE = [
        'placed' => [SellerOrder::NEW],
        'accepted' => [SellerOrder::ACCEPTED, SellerOrder::PACKED],
        'ready' => [SellerOrder::PACKED],
        'pickup' => [SellerOrder::PACKED],
        'sent' => [SellerOrder::HANDED_OVER],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function of(string $side): array
    {
        return $side === self::BUYER ? self::OF_BUYER : self::OF_SELLER;
    }

    public static function eventOf(string $side, string $key): ?string
    {
        foreach (self::of($side) as $event => $row) {
            if (in_array($key, $row['keys'], true)) {
                return $event;
            }
        }

        return null;
    }

    /** The words a notice has. @return list<string> title, body, sms */
    public static function parts(string $side, string $event): array
    {
        return match (true) {
            $side === self::SELLER => ['title', 'body'],
            self::OF_BUYER[$event]['sms_only'] ?? false => ['sms'],
            default => ['title', 'body', 'sms'],
        };
    }

    public static function isMust(string $event): bool
    {
        return (bool) (self::OF_BUYER[$event]['must'] ?? true);
    }

    /** What a buyer can switch off. @return list<string> */
    public static function optional(): array
    {
        return array_keys(array_filter(self::OF_BUYER, fn (array $row) => ! $row['must']));
    }

    public static function stillTrue(string $event, string $state): bool
    {
        return ! isset(self::WHILE[$event]) || in_array($state, self::WHILE[$event], true);
    }

    public static function label(string $side, string $event): string
    {
        return (string) __('order_messages.events.'.$side.'.'.$event);
    }
}
