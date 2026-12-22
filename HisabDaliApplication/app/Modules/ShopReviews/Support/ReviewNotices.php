<?php

namespace App\Modules\ShopReviews\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\Notifications\Support\Notify;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Support\Access\PlatformRoles;
use App\Support\Display;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M20.03 Who hears of a review: the seller's people who see orders
 * (review.for_seller), the buyer who has an account (review.for_buyer),
 * HisabDali's admins who decide about them (review.for_support), and the
 * buyer who wrote nothing yet (review.remind, in the app only). The words
 * of a review are never in it. A notice that fails never undoes anything.
 * Added by hand (batch 17).
 */
final class ReviewNotices
{
    public static function seller(ShopReview $review, string $key, string $subject = ''): void
    {
        self::send($review->business()->first(), null, 'review.for_seller', 'seller.'.$key, self::fill($review), $review->getKey().':'.$subject, route('panel.reviews.index', ['status' => 'all'], absolute: false).'#r-'.$review->getKey());
    }

    public static function buyer(ShopReview $review, string $key, string $subject = ''): void
    {
        $order = $review->order?->shopOrder;

        if ($review->user_id !== null && $order !== null) {
            self::send(null, [(string) $review->user_id], 'review.for_buyer', 'buyer.'.$key, self::fill($review), $review->getKey().':'.$subject, route('shop.order.review', [$order->number, $review->order->number], absolute: false));
        }
    }

    public static function support(ShopReview $review): void
    {
        $roles = PlatformRoles::rolesFor('admin.review.decide');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
        self::send(null, $admins, 'review.for_support', 'support.reported', self::fill($review), (string) $review->getKey(), route('admin.reviews.show', $review->getKey(), absolute: false));
    }

    /** @return int 1 when the buyer was told now, 0 when they had heard it before */
    public static function remind(SellerOrder $order): int
    {
        $first = $order->takenLines()->first();
        $more = $order->takenLines()->count() - 1;

        return self::send(null, [(string) $order->buyer_user_id], 'review.remind', $more > 0 ? 'remind.many' : 'remind.one', fn () => ['product' => (string) $first?->name, 'more' => Display::number($more)],
            (string) $order->getKey(), route('shop.order.review', [$order->shopOrder->number, $order->number], absolute: false));
    }

    private static function fill(ShopReview $review): \Closure
    {
        $review->loadMissing(['line', 'order']);

        return fn (string $locale) => ['product' => (string) $review->line?->name, 'order' => (string) $review->order?->number, 'stars' => Display::number($review->stars), 'reason' => $review->hidden_reason === null ? '' : __('shop_review.reasons.'.$review->hidden_reason, [], $locale)];
    }

    /** @param list<string>|null $userIds */
    private static function send(?Business $business, ?array $userIds, string $type, string $key, \Closure $fill, string $subject, string $url): int
    {
        if ($business === null && ($userIds === null || $userIds === [])) {
            return 0;
        }

        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('shop_review.notice.'.$key.'.'.$part, $fill($locale), $locale), '{}', '()');
            }
        }

        try {
            return Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($key.':'.$subject, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('shop_reviews.notice failed', ['type' => $type, 'subject' => $subject, 'error' => $e->getMessage()]);

            return 0;
        }
    }
}
