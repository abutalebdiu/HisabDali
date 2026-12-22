<?php

namespace App\Modules\LaunchReview\Support;

use App\Models\Membership;
use App\Models\Setting;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M26.05 Is the shop open to everybody. The settings row
 * "launch_review.shop" holds one of three:
 *
 *   trial   nobody decided yet, and what every installation starts with: the
 *           shop works as before, but search engines are asked to stay away;
 *   closed  only HisabDali's admins and people of a business see the shop's
 *           pages; orders already placed can be followed as always;
 *   open    launched. Refused unless the security review counts.
 *
 * The shop does not close by itself when a review ends: the admins are
 * told, and closing is theirs to decide. Added by hand (batch 18).
 */
final class ShopDoor
{
    public const KEY = 'launch_review.shop';

    public const TRIAL = 'trial';

    public const CLOSED = 'closed';

    public const OPEN = 'open';

    /** Pages where something is looked for, put in the bag or bought. An order's own pages, payments, pictures and complaints are not among them. */
    public const PAGES = ['shop.index', 'shop.products', 'shop.show', 'shop.seller', 'shop.store', 'shop.contact', 'shop.contact.store', 'shop.cart', 'shop.cart.*', 'shop.checkout', 'shop.checkout.*',
        'shop.product_reviews', 'shop.store_reviews', 'shop.wishlist', 'shop.wishlist.*', 'shop.offer.*', 'shop.quote', 'shop.quote.*', 'shop.big.*', 'shop.ad', 'search', 'account.offers.buy'];

    public static function state(): string
    {
        return self::row()['state'];
    }

    /** @return array{state: string, at: ?string, by: ?string} */
    public static function row(): array
    {
        try {
            $value = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No settings table yet.
            $value = [];
        }

        return ['state' => in_array($value['state'] ?? null, [self::CLOSED, self::OPEN], true) ? $value['state'] : self::TRIAL, 'at' => $value['at'] ?? null, 'by' => $value['by'] ?? null];
    }

    /** @throws LaunchException not_passed, same_state */
    public static function set(string $state, string $reason, string $userId): void
    {
        DB::transaction(function () use ($state, $reason, $userId) {
            // The review cannot end between the look and the switch.
            LaunchReviews::lock();
            $old = self::state();

            if ($old === $state) {
                throw new LaunchException('same_state');
            }

            if ($state === self::OPEN && ! LaunchReviews::passes()) {
                throw new LaunchException('not_passed');
            }

            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => ['state' => $state, 'at' => now()->toIso8601String(), 'by' => $userId]]);
            Audit::record('platform.launch_review.shop', $setting, summary: __('launch_review.audit.shop.'.$state, [], 'bn'), changes: ['state' => [$old, $state]], meta: ['reason' => $reason], business: false);
        });
    }

    public static function isShopPage(Request $request): bool
    {
        return $request->routeIs(...self::PAGES);
    }

    /** People who see a closed shop: HisabDali's admins, and whoever works in a business, for they fill it. */
    public static function maySee(): bool
    {
        if (Auth::guard('admin')->user()?->isPlatformAdmin()) {
            return true;
        }

        $userId = Auth::guard('web')->id();

        return $userId !== null && Membership::query()->withoutGlobalScope('business')->where('user_id', $userId)->where('status', Membership::ACTIVE)->exists();
    }
}
