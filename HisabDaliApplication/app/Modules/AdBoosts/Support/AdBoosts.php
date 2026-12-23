<?php

namespace App\Modules\AdBoosts\Support;

use App\Modules\AdBoosts\Models\AdOrder;
use App\Modules\AdBoosts\Models\AdOrderPayment;
use App\Modules\AdBoosts\Models\AdPrice;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdCatalog;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdTree;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M80.10, M80.11 What a paid order does for its ad, and what of the money
 * goes back. Beside Ads and AdPhotos it is the only place that writes
 * listed_at and the four "_until" times of an ad.
 *
 *     paid ─(the ad is seen by everybody)─▶ runs ─▶ over
 *      └─(it is still being checked)─▶ waits, and starts with the approval
 *
 * bump puts the ad on top of the list once; the others run for days by the
 * calendar, and buying the same again adds days. One more ad ("extra") is a
 * place that belongs to one draft.
 *
 * Money back: what never ran goes back whole, whoever ended the ad. When it
 * ran already and HisabDali refuses the ad, takes it down or shuts the person
 * out, the days not used go back. When the poster sells, closes or changes it,
 * nothing does. Paid online it goes the way of online refunds; else the order
 * waits for the finance admin. All steps take the ad's row first, then the
 * order. Added by hand (batch 20).
 */
final class AdBoosts
{
    /** The poster ended it, or its days are over. */
    private const ENDED = [Ad::SOLD, Ad::CLOSED, Ad::EXPIRED];

    /**
     * What the page of one ad offers: features that are on and have a price.
     *
     * @return array<string, array{options: list<array{days: ?int, paisa: int}>, why: ?string}> why = a word of ad_boosts.why, or null when it can be bought now
     */
    public static function offers(Ad $ad): array
    {
        $out = [];

        foreach (AdPrices::offered($ad) as $feature => $options) {
            $why = self::whyNot($ad, $feature);

            if ($why === null && in_array($feature, AdPrice::FOR_DAYS, true)) {
                $left = self::daysLeft($ad, $feature);
                $options = array_values(array_filter($options, fn (array $o) => $o['days'] <= $left));
                $why = $options === [] ? 'days_left' : null;
            }

            $out[$feature] = ['options' => $why === null ? $options : [], 'why' => $why];
        }

        return $out;
    }

    /** Why this cannot be bought for the ad now (lang ad_boosts.why.*), or null. */
    public static function whyNot(Ad $ad, string $feature): ?string
    {
        if (AdSanction::query()->running()->where('user_id', $ad->user_id)->whereIn('kind', [AdSanction::HIDDEN, AdSanction::BANNED])->exists()) {
            return 'banned';
        }

        if ($feature === 'extra') {
            return match (true) {
                ! $ad->isDraft() => 'state',
                self::hasExtra($ad) => 'have_it',
                ! self::needsExtra($ad) => 'free_left',
                default => null,
            };
        }

        return match (true) {
            ! $ad->isLive() && $ad->state !== Ad::REVIEW => 'state',
            $ad->held_at !== null => 'held',
            $ad->low_until?->isFuture() ?? false => 'low',
            // One that is approved now stands on top anyway.
            $feature === 'bump' && $ad->state === Ad::REVIEW => 'wait_live',
            $feature === 'spotlight' && ! self::spotlightRoom($ad) => 'full',
            default => null,
        };
    }

    /** Whole days this feature could still run on the ad. */
    public static function daysLeft(Ad $ad, string $feature): int
    {
        $from = self::from($ad, $feature);
        $until = $ad->expires_at?->isFuture() ? $ad->expires_at : now()->addDays($ad->category === null ? (int) AdSettings::get('life_days') : AdTree::lifeDays($ad->category));

        return $until->lte($from) ? 0 : (int) ceil($from->diffInSeconds($until) / 86400);
    }

    /** Paid orders that work for this ad now. @return Collection<int, AdOrder> */
    public static function running(string $adId): Collection
    {
        return AdOrder::query()->standing()->where('ad_id', $adId)->whereNotNull('starts_at')->where('ends_at', '>', now())->orderBy('ends_at')->get();
    }

    // ------------------------------------------------ one more ad than is free

    /** All free places of the group are taken, and none belongs to this draft. */
    public static function needsExtra(Ad $ad): bool
    {
        if ($ad->category === null || $ad->user === null) {
            return false;
        }

        $group = AdTree::group($ad->category);
        $kept = $ad->counted_group === $group && $ad->counted_at !== null && $ad->counted_at->gt(now()->subDays((int) AdSettings::get('limit_days')));

        // A place of the package of its business comes first (M80.12).
        return ! ($kept && AdPackages::keeps($ad)) && AdPackages::room($ad) === null && Ads::left($ad->user, $group, $ad) === 0;
    }

    /** A place was bought for this ad, and it was not used up. */
    public static function hasExtra(Ad $ad): bool
    {
        return self::extras()->where('ad_id', $ad->getKey())->exists();
    }

    /** For Ads::left(): ads with a place of their own take no free one. */
    public static function withoutExtra(): Closure
    {
        return fn ($q) => $q->selectRaw('1')->from('ad_orders')->whereColumn('ad_orders.ad_id', 'ads.id')->where('ad_orders.feature', 'extra')->where('ad_orders.state', AdOrder::PAID)
            ->whereNull('ad_orders.back_state')->where(fn ($w) => $w->whereNull('ad_orders.ends_at')->orWhere('ad_orders.ends_at', '>', now()));
    }

    /** The ad is being sent (Ads::send holds its row): the place it was bought for begins, for as long as an ad lives, never shorter than the days free places are counted in. */
    public static function useExtra(Ad $ad): void
    {
        $order = self::extras()->where('ad_id', $ad->getKey())->whereNull('starts_at')->orderBy('paid_at')->lockForUpdate()->first();

        if ($order !== null) {
            $order->forceFill(['starts_at' => now(), 'ends_at' => now()->addDays(max((int) AdSettings::get('limit_days'), AdTree::lifeDays($ad->category))), 'ad_number' => $ad->number, 'ad_title' => $ad->title])->save();
        }
    }

    // ------------------------------------------------------------- the steps

    /** Starts what was paid when everybody sees the ad. The ad's row is locked. */
    public static function begin(AdOrder $order, Ad $ad): bool
    {
        if (! $order->isPaid() || $order->back_state !== null || $order->starts_at !== null || $order->feature === 'extra' || ! $ad->isShown()) {
            return false;
        }

        if ($order->feature === 'bump') {
            $ad->forceFill(['listed_at' => now()]);
            $order->forceFill(['starts_at' => now(), 'ends_at' => now()]);
        } else {
            $from = self::from($ad, $order->feature);
            $order->forceFill(['starts_at' => $from, 'ends_at' => $from->copy()->addDays((int) $order->days)]);
            $ad->forceFill([$order->feature.'_until' => $order->ends_at]);
        }

        $ad->saveQuietly();
        $order->save();
        Audit::record('market.ad_order.started', $order, summary: __('ad_boosts.audit.started', ['number' => $order->number], 'bn'), meta: ['feature' => $order->feature, 'until' => $order->ends_at->toIso8601String()], business: false);

        return true;
    }

    /** M80.12: an ad of a business with a package goes on top of the list once more. Its row is locked; false when not everybody sees it. */
    public static function lift(Ad $row): bool
    {
        return $row->isShown() && $row->forceFill(['listed_at' => now()])->saveQuietly();
    }

    /**
     * The state of an ad moved (Ad::booted): what waited starts, or its money
     * goes back. Inside the step that moved it, with the ad's row locked. A
     * fault here never stops that step; the job puts it right.
     */
    public static function stateChanged(Ad $ad): void
    {
        if (! in_array($ad->state, [Ad::LIVE, Ad::REJECTED, ...self::ENDED], true)) {
            return;
        }

        try {
            DB::transaction(function () use ($ad) {
                foreach (AdOrder::query()->where('ad_id', $ad->getKey())->where(fn ($q) => $q->where('state', AdOrder::OPEN)->orWhere(fn ($w) => $w->standing()))->orderBy('paid_at')->orderBy('id')->lockForUpdate()->get() as $order) {
                    if ($order->isOpen()) {
                        $ad->state === Ad::LIVE || AdOrders::callOff($order, 'ad_gone');
                    } elseif ($order->starts_at === null && self::begin($order, $ad)) {
                        AdBoostNotices::poster($order, 'started');
                    } else {
                        self::settle($order, $ad);
                    }
                }
            });
        } catch (Throwable $e) {
            Log::warning('ad_boosts.state failed', ['ad' => $ad->number, 'error' => $e->getMessage()]);
        }
    }

    /** Whether money of this order must go back, and if so writes it down. The ad's row and the order's are locked. */
    public static function settle(AdOrder $order, ?Ad $ad): bool
    {
        if (! $order->isPaid() || $order->back_state !== null) {
            return false;
        }

        $why = match (true) {
            // The place of one more ad waits on its draft for as long as the draft is there.
            $order->starts_at === null && ($ad === null || in_array($ad->state, self::ENDED, true)) => 'never',
            $ad === null => null,
            $ad->state === Ad::REJECTED => 'refused',
            AdSanction::banOf((string) $ad->user_id) !== null => 'banned',
            default => null,
        };
        $paisa = $why === null ? 0 : self::unused($order, $ad);

        if ($paisa < 1) {
            return false;
        }

        $online = $order->payments()->where('status', AdOrderPayment::APPROVED)->first()?->onlinePayment;
        $order->forceFill(['back_state' => $online === null ? AdOrder::DUE : AdOrder::REFUND, 'back_why' => $why, 'back_paisa' => $paisa, 'back_at' => now()])->save();
        Audit::record('platform.ad_order.back_due', $order, summary: __('ad_boosts.audit.back_due', ['number' => $order->number], 'bn'), meta: ['why' => $why, 'paisa' => $paisa], business: false);

        if ($online instanceof OnlinePayment) {
            // The poster hears of it from there (AdPurpose::tellRefund).
            Refunds::owe($online, null, $paisa, 'called_off');
        } else {
            AdBoostNotices::poster($order, 'back_due');
            AdBoostNotices::finance($order, 'back');
        }

        if ($ad !== null && in_array($order->feature, AdPrice::FOR_DAYS, true)) {
            // Its days no longer count; those of another order do.
            $last = AdOrder::query()->standing()->where('ad_id', $ad->getKey())->where('feature', $order->feature)->max('ends_at');
            $ad->forceFill([$order->feature.'_until' => $last])->saveQuietly();
        }

        return true;
    }

    /** What was paid for and not used, in paisa: all of it before it ran, then by whole days left. */
    public static function unused(AdOrder $order, ?Ad $ad): int
    {
        if ($order->starts_at === null) {
            return (int) $order->total_paisa;
        }

        if ($order->feature === 'extra') {
            // Refused before anybody saw the ad: the place was of no use.
            return $ad !== null && $ad->listed_at === null ? (int) $order->total_paisa : 0;
        }

        if ($order->days === null || $order->ends_at === null || $order->ends_at->isPast()) {
            return 0;
        }

        $from = $order->starts_at->isFuture() ? $order->starts_at : now();
        $days = min((int) $order->days, (int) floor($from->diffInSeconds($order->ends_at) / 86400));

        return intdiv((int) $order->total_paisa * $days, (int) $order->days);
    }

    /**
     * The job: starts what still waits, writes down what has to go back, and
     * tells once that days are over.
     *
     * @return array{started: int, back: int, over: int}
     */
    public static function run(): array
    {
        $done = ['started' => 0, 'back' => 0, 'over' => 0];
        $most = (int) AdSettings::get('batch');
        $banned = fn ($q) => $q->selectRaw('1')->from('ad_sanctions')->whereColumn('ad_sanctions.user_id', 'ad_orders.user_id')->where('ad_sanctions.kind', AdSanction::BANNED)->whereNull('ad_sanctions.lifted_at')
            ->where('ad_sanctions.from_at', '<=', now())->where(fn ($w) => $w->whereNull('ad_sanctions.until_at')->orWhere('ad_sanctions.until_at', '>', now()));
        $ids = AdOrder::query()->standing()->leftJoin('ads', 'ads.id', '=', 'ad_orders.ad_id')->where(fn ($q) => $q
            ->where(fn ($w) => $w->whereNull('ad_orders.starts_at')->where(fn ($x) => $x->whereNull('ads.id')->orWhereIn('ads.state', [Ad::REJECTED, ...self::ENDED])->orWhereExists($banned)->orWhere(fn ($y) => $y->where('ads.state', Ad::LIVE)->where('ad_orders.feature', '!=', 'extra'))))
            ->orWhere(fn ($w) => $w->where('ad_orders.ends_at', '>', now())->where(fn ($x) => $x->where('ad_orders.feature', '!=', 'extra')->orWhereNull('ads.listed_at'))->where(fn ($x) => $x->where('ads.state', Ad::REJECTED)->orWhere(fn ($y) => $y->whereNotNull('ads.id')->whereExists($banned)))))
            ->orderBy('ad_orders.paid_at')->limit($most)->pluck('ad_orders.id');

        foreach ($ids as $id) {
            try {
                $what = AdOrders::locked((string) $id, fn (AdOrder $order, ?Ad $ad) => match (true) {
                    $ad !== null && $order->starts_at === null && self::begin($order, $ad) => 'started',
                    self::settle($order, $ad) => 'back',
                    default => null,
                });

                if ($what !== null) {
                    $done[$what]++;
                    $what === 'started' && AdBoostNotices::poster(AdOrder::query()->findOrFail($id), 'started');
                }
            } catch (Throwable $e) {
                Log::warning('ad_boosts.job failed', ['order' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        foreach (AdOrder::query()->standing()->whereIn('feature', AdPrice::FOR_DAYS)->whereNull('told_over_at')->where('ends_at', '<=', now())->with('ad')->orderBy('ends_at')->limit($most)->get() as $order) {
            if (AdOrder::query()->whereKey($order->getKey())->whereNull('told_over_at')->update(['told_over_at' => now()]) === 1) {
                // Bought twice, it still runs: nothing to tell.
                $order->ad?->isLive() && ! $order->ad->has($order->feature) && AdBoostNotices::poster($order, 'over');
                $done['over']++;
            }
        }

        return $done;
    }

    // ------------------------------------------------------------ front page

    /** Ads on the front page now, at most spotlight_slots; more than that take turns. @return Collection<int, Ad> */
    public static function spotlight(): Collection
    {
        try {
            return Ad::query()->shown()->where('ads.spotlight_until', '>', now())->with(AdCatalog::WITH)->inRandomOrder()->limit((int) AdSettings::get('spotlight_slots'))->get();
        } catch (Throwable) {
            // No tables yet: the front page opens without them.
            return collect();
        }
    }

    private static function spotlightRoom(Ad $ad): bool
    {
        if ($ad->has('spotlight')) {
            return true;
        }

        $taken = Ad::query()->live()->whereKeyNot($ad->getKey())->where('spotlight_until', '>', now())->pluck('id')
            // Paid and waiting for the approval, or the money is being checked.
            ->merge(AdOrder::query()->where('feature', 'spotlight')->where('ad_id', '!=', $ad->getKey())->where(fn ($q) => $q->where(fn ($w) => $w->standing()->whereNull('starts_at'))
                ->orWhere(fn ($w) => $w->where('state', AdOrder::OPEN)->whereHas('payments', fn ($p) => $p->where('status', AdOrderPayment::PENDING))))->pluck('ad_id'))->unique()->count();

        return $taken < (int) AdSettings::get('spotlight_slots');
    }

    private static function from(Ad $ad, string $feature): Carbon
    {
        $until = $ad->{$feature.'_until'};

        return $until !== null && $until->isFuture() ? $until->copy() : now();
    }

    private static function extras()
    {
        return AdOrder::query()->standing()->where('feature', 'extra')->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** The marks that run now, with their last day, for the poster's own pages. @return array<string, string> feature => date */
    public static function marks(Ad $ad): array
    {
        $out = [];

        foreach (AdPrice::FOR_DAYS as $feature) {
            if ($ad->has($feature)) {
                $out[$feature] = Display::date($ad->{$feature.'_until'}->copy()->timezone('Asia/Dhaka'));
            }
        }

        return $out;
    }
}
