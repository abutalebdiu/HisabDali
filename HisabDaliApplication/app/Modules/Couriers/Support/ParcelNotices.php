<?php

namespace App\Modules\Couriers\Support;

use App\Models\Business;
use App\Modules\Couriers\Models\Parcel;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M19.04 News of parcels: the seller's people when they have something to do
 * (parcel.for_seller), the buyer with an account when the goods are out for
 * delivery (order.for_buyer). In the app and by push only; a notice that
 * fails never undoes anything. Added by hand (batch 17).
 */
final class ParcelNotices
{
    /** Our server heard it from the courier; what a person wrote down needs no notice to the same people. */
    public static function moved(Parcel $parcel): void
    {
        if (in_array($parcel->state, [Parcel::HELD, Parcel::DELIVERED, Parcel::PARTLY, Parcel::RETURNING, Parcel::RETURNED, Parcel::LOST], true)) {
            self::seller($parcel, $parcel->state);
        }

        if ($parcel->state === Parcel::OUT && ($order = $parcel->order)?->buyer_user_id !== null && $order->shopOrder !== null) {
            self::send($parcel, null, [(string) $order->buyer_user_id], 'order.for_buyer', 'buyer_out', route('shop.order', $order->shopOrder->number, absolute: false));
        }
    }

    public static function seller(Parcel $parcel, string $key): void
    {
        self::send($parcel, Business::query()->find($parcel->business_id), null, 'parcel.for_seller', $key, route('panel.parcels.show', $parcel, absolute: false));
    }

    public static function keys(Parcel $parcel): void
    {
        self::send($parcel, Business::query()->find($parcel->business_id), null, 'parcel.for_seller', 'keys', route('panel.seller_couriers.index', absolute: false), now()->format('Ymd'));
    }

    /** @param list<string>|null $userIds */
    private static function send(Parcel $parcel, ?Business $business, ?array $userIds, string $type, string $key, string $url, string $subject = ''): void
    {
        if ($business === null && $userIds === null) {
            return;
        }

        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            $fill = ['number' => (string) $parcel->order?->number, 'courier' => (string) $parcel->courier?->label($locale)];
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('parcel.notice.'.$key.'.'.$part, $fill, $locale), '{}', '()');
            }
        }

        try {
            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr(($key === 'keys' ? $parcel->business_id.$parcel->courier_id : $parcel->getKey()).':'.$key.':'.($subject ?: $parcel->moved_at?->format('ymdHi')), 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('couriers.notice failed', ['type' => $type, 'parcel' => (string) $parcel->getKey(), 'error' => $e->getMessage()]);
        }
    }
}
