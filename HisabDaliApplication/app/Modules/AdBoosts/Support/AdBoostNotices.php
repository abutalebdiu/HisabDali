<?php

namespace App\Modules\AdBoosts\Support;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\AdBoosts\Models\AdOrder;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSmsSender;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Support\Access\PlatformRoles;
use App\Support\Display;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M80.09, M80.11 What the poster and the finance admins hear about paid orders and the days of an ad, in both languages, after the step is kept. A notice that fails undoes nothing. Added by hand (batch 20). */
final class AdBoostNotices
{
    /** The money is there: with what happens next, and the receipt by SMS while the admin's switch is on. */
    public static function paid(AdOrder $order): void
    {
        if ($order->back_state !== null) {
            // It goes back at once: that was told already.
            return;
        }

        self::poster($order, $order->starts_at !== null ? 'running' : ($order->feature === 'extra' ? 'extra' : 'waits'));
        $user = $order->user;

        if ($user instanceof User) {
            $locale = $user->locale === 'en' ? 'en' : 'bn';
            DB::afterCommit(function () use ($order, $user, $locale) {
                AdSmsSender::queue($user, 'receipt', 'ad_boosts.sms.receipt', ['number' => $order->number, 'amount' => OwnPayments::money((int) $order->total_paisa, $locale)], (string) $order->getKey(), $order->ad);
            });
        }
    }

    /**
     * running, waits, extra, started, over, refused, back_due, back_done, back_waived.
     *
     * @param  array<string, string>  $more
     */
    public static function poster(AdOrder $order, string $key, array $more = [], string $again = ''): void
    {
        self::send([(string) $order->user_id], 'ad.for_poster', $key, fn () => $more + [
            'number' => (string) $order->number, 'what' => $order->what(), 'title' => (string) $order->ad_title, 'amount' => $order->totalText(),
            'until' => $order->feature === 'bump' ? '' : AdOrder::day($order->ends_at), 'back' => Money::show((int) $order->back_paisa),
        ], $order->getKey().$again, $order->ad_id !== null && in_array($key, ['over', 'extra'], true) ? route($key === 'over' ? 'account.ads.boost' : 'ads.look', $order->ad_id, false) : route('account.ad_orders.show', $order, false));
    }

    /** @param string $key sent (a payment to compare), back (money to give back) */
    public static function finance(AdOrder $order, string $key): void
    {
        $roles = PlatformRoles::rolesFor('admin.ad_order.update');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();

        self::send($admins, 'payment.for_finance', 'admin_'.$key, fn () => ['number' => (string) $order->number, 'amount' => $order->totalText(), 'back' => Money::show((int) $order->back_paisa)],
            $order->getKey().':'.($order->payments()->count()), route('admin.ad_orders.show', $order, false));
    }

    /** The days of the ad itself (AdLife): expiring, expired. */
    public static function ad(Ad $ad, string $key): void
    {
        $day = fn () => Display::date($ad->expires_at->copy()->timezone('Asia/Dhaka'));
        self::send([(string) $ad->user_id], 'ad.for_poster', $key, fn () => ['number' => (string) $ad->number, 'title' => (string) $ad->title, 'date' => $day()],
            $ad->getKey().$ad->expires_at->format('Ymd'), route('account.ads.show', $ad, false));

        if ($key === 'expiring' && $ad->user !== null) {
            $was = app()->getLocale();
            app()->setLocale($ad->user->locale === 'en' ? 'en' : 'bn');
            $date = $day();
            app()->setLocale($was);
            DB::afterCommit(fn () => AdSmsSender::queue($ad->user, 'expiring', 'ad_boosts.sms.expiring', ['number' => (string) $ad->number, 'date' => $date], $ad->getKey().$ad->expires_at->format('Ymd'), $ad));
        }
    }

    /**
     * @param  list<string>  $userIds
     * @param  Closure(): array<string, string>  $values  made in each language
     */
    private static function send(array $userIds, string $type, string $key, Closure $values, string $subject, string $path): void
    {
        if ($userIds === []) {
            return;
        }

        $texts = [];
        $was = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $fill = $values();

                foreach (['title', 'body'] as $part) {
                    // The template marks its places with {}: what people wrote must not look like one.
                    $texts[$part][$locale] = strtr(trim((string) __('ad_boosts.notice.'.$key.'.'.$part, $fill)), '{}', '()');
                }
            }
        } finally {
            app()->setLocale($was);
        }

        DB::afterCommit(function () use ($userIds, $type, $key, $texts, $subject, $path) {
            try {
                Notify::send(null, $userIds, $type, $texts + ['_dedupe' => mb_substr($key.':'.$subject, 0, 80)], $path);
            } catch (Throwable $e) {
                Log::warning('ad_boosts.notice failed', ['key' => $key, 'error' => $e->getMessage()]);
            }
        });
    }
}
