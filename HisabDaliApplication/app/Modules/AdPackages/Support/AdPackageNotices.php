<?php

namespace App\Modules\AdPackages\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\AdPackages\Models\AdPackageOrder;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\PlatformRoles;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M80.12 What the people of the business who may see its packages, and the finance admins, hear in the app, in both languages, after the step is kept. A notice that fails undoes nothing. Added by hand (batch 22), like AdBoostNotices. */
final class AdPackageNotices
{
    /**
     * running, later, refused, ending, over, revoked, back_done, back_waived.
     *
     * @param  array<string, string>  $more
     */
    public static function business(AdPackageOrder $order, string $key, array $more = [], string $again = ''): void
    {
        $order->loadMissing('business');
        $page = in_array($key, ['ending', 'over'], true) ? route('panel.ad_package.index', ['business' => $order->business_id], false) : route('panel.ad_package.order', ['order' => $order, 'business' => $order->business_id], false);
        self::send($order->business, null, 'ad_package.for_business', $key, fn () => $more + [
            'number' => (string) $order->number, 'what' => $order->what(), 'name' => $order->label(), 'amount' => $order->totalText(), 'from' => AdPackageOrder::day($order->starts_at), 'until' => AdPackageOrder::day($order->ends_at), 'back' => Money::show((int) $order->back_paisa),
        ], $order->getKey().$again, $page);
    }

    /** @param string $key sent (a payment to compare), back (money to give back) */
    public static function finance(AdPackageOrder $order, string $key): void
    {
        $roles = PlatformRoles::rolesFor('admin.ad_order.update');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

        if ($admins !== []) {
            self::send(null, $admins, 'payment.for_finance', 'admin_'.$key, fn () => ['number' => (string) $order->number, 'amount' => $order->totalText(), 'back' => Money::show((int) $order->back_paisa)],
                $order->getKey().':'.$order->payments()->count(), route('admin.ad_package_orders.show', $order, false));
        }
    }

    /** An admin took down the words of a shop's page. */
    public static function words(Business $business, string $reason, string $again): void
    {
        self::send($business, null, 'ad_package.for_business', 'words', fn () => ['reason' => $reason], $business->getKey().$again, route('panel.ad_package.shop', ['business' => $business->getKey()], false));
    }

    /**
     * @param  list<string>|null  $userIds
     * @param  Closure(): array<string, string>  $values  made in each language
     */
    private static function send(?Business $business, ?array $userIds, string $type, string $key, Closure $values, string $subject, string $path): void
    {
        $texts = [];
        $was = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $fill = $values();

                foreach (['title', 'body'] as $part) {
                    // The template marks its places with {}: what people wrote must not look like one.
                    $texts[$part][$locale] = strtr(trim((string) __('ad_package.notice.'.$key.'.'.$part, $fill)), '{}', '()');
                }
            }
        } finally {
            app()->setLocale($was);
        }

        DB::afterCommit(function () use ($business, $userIds, $type, $key, $texts, $subject, $path) {
            try {
                Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($key.':'.$subject, 0, 80)], $path);
            } catch (Throwable $e) {
                Log::warning('ad_packages.notice failed', ['key' => $key, 'error' => $e->getMessage()]);
            }
        });
    }
}
