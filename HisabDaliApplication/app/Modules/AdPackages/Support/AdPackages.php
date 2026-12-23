<?php

namespace App\Modules\AdPackages\Support;

use App\Models\Business;
use App\Modules\AdBoosts\Support\AdBoosts;
use App\Modules\AdPackages\Models\AdPackage;
use App\Modules\AdPackages\Models\AdPackageOrder;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M80.12 What a package does for the ads of a business while its months run,
 * and the only place that writes ads.package_order_id and
 * ads.package_top_until:
 *
 *  - places: an ad in the name of the business takes a place of the package
 *    before a free one of the person, "ads_more" of them in the same days the
 *    free ones are counted in; one that is closed or sold gives its place
 *    back, like a free one. After the months are over the ads stay to their
 *    own last day, only no new ones come over the free number;
 *  - TOP: the business picks which of its ads stand on top, "top_count" at
 *    once. The mark ends by itself with the months. A paid TOP of an ad
 *    (AdBoosts) is another column and is never touched;
 *  - lifts: every "lift_hours" its ads go to the top of the list by
 *    themselves (AdBoosts::lift), the oldest first, a few at a time, only
 *    between the two hours of the settings, and only ads that everybody sees.
 *
 * What was paid runs on when the admin stops selling packages. Lock order: the
 * business (locked()), then the ad's row, then the rest. Added by hand
 * (batch 22).
 */
final class AdPackages
{
    /** The job comes every so many minutes (routes/console.php); a business's lifts are spread over them. */
    public const EVERY = 10;

    /** How a row of an order is locked: an ad that takes a place of it at the same moment (a foreign key) does not have to wait, and nobody waits in a ring. */
    public const LOCK = 'for no key update';

    /** The months that run now, or null. Of a business that is closed or shut nothing runs. */
    public static function running(?string $businessId): ?AdPackageOrder
    {
        return $businessId === null ? null : AdPackageOrder::query()->running()->where('business_id', $businessId)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('businesses')->whereColumn('businesses.id', 'ad_package_orders.business_id')->where('businesses.status', 'active'))
            ->with('category')->orderBy('starts_at')->first();
    }

    /** Until when what the business has paid for goes on, the months that come later counted in. */
    public static function paidUntil(string $businessId): ?Carbon
    {
        $last = AdPackageOrder::query()->standing()->where('business_id', $businessId)->where('ends_at', '>', now())->max('ends_at');

        return $last === null ? null : Carbon::parse($last);
    }

    /** Packages that can be bought now; none while the admin does not sell them. @return Collection<int, AdPackage> */
    public static function offered(): Collection
    {
        return AdSettings::get('packages_on') ? AdPackage::query()->where('is_active', true)->with('category.parent')->ordered()->get() : collect();
    }

    /** An active package: without one the switch stays off. Its price is always more than nothing. */
    public static function hasOne(?string $exceptId = null): bool
    {
        return AdPackage::query()->where('is_active', true)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
    }

    /** In the menu of the business: while packages are sold, or once it bought one. */
    public static function inPanel(Business $business): bool
    {
        return (bool) AdSettings::get('packages_on') || AdPackageOrder::query()->where('business_id', $business->getKey())->exists();
    }

    // --------------------------------------------------------------- places

    /** Ads that stand on a place of a package now. */
    public static function used(string $businessId, ?Ad $but = null): int
    {
        return Ad::query()->where('business_id', $businessId)->whereNotNull('package_order_id')->where('counted_at', '>', now()->subDays((int) AdSettings::get('limit_days')))
            ->whereNotIn('state', [Ad::CLOSED, Ad::SOLD])->when($but !== null, fn ($q) => $q->whereKeyNot($but->getKey()))->count();
    }

    /** The package with a place for this ad, or null. */
    public static function room(Ad $ad): ?AdPackageOrder
    {
        $order = self::running($ad->business_id);

        return $order !== null && $order->ads_more > 0 && $order->fits($ad) && self::used((string) $ad->business_id, $ad) < $order->ads_more ? $order : null;
    }

    /** An ad with a place of a package still has a right to it: same business, and the package holds for it. True for every other ad. */
    public static function keeps(Ad $ad): bool
    {
        if ($ad->package_order_id === null) {
            return true;
        }

        $order = AdPackageOrder::query()->with('category')->find($ad->package_order_id);

        return $order !== null && $order->business_id === $ad->business_id && $order->fits($ad);
    }

    /**
     * An ad is being sent (Ads::send holds its row and counts one at a time):
     * which place it stands on. Written on the row; the caller saves it.
     *
     * @param  bool  $has  it has a place from before, of the package or a free one
     * @param  bool  $paid  one more ad was bought for it (AdBoosts): it needs none of these
     * @return bool it still has the place from before
     */
    public static function place(Ad $row, bool $has, bool $paid): bool
    {
        $has = $has && self::keeps($row);

        if (! $has) {
            $row->package_order_id = $paid ? null : self::room($row)?->getKey();
        }

        if ($row->package_top_until?->isFuture() && ! (self::running($row->business_id)?->fits($row) ?? false)) {
            // It is in another name, category or district now.
            $row->package_top_until = null;
        }

        return $has;
    }

    // ------------------------------------------------------------------ TOP

    /** Ads the package keeps on top now, also one that is being changed or looked at again. @return Builder<Ad> */
    public static function onTop(string $businessId): Builder
    {
        return Ad::query()->where('business_id', $businessId)->where('package_top_until', '>', now());
    }

    /** @throws AdPackageException none, top_none, top_full, top_state, top_fits */
    public static function putOnTop(Business $business, string $adId): Ad
    {
        return self::locked((string) $business->getKey(), function () use ($business, $adId) {
            $order = self::running((string) $business->getKey()) ?? throw new AdPackageException('none');

            if ($order->top_count < 1) {
                throw new AdPackageException('top_none');
            }

            $row = self::ad($business, $adId);

            if ($row->package_top_until?->isFuture()) {
                return $row;
            }

            if (! $row->isShown() || $row->low_until?->isFuture()) {
                throw new AdPackageException('top_state');
            }

            if (! $order->fits($row)) {
                throw new AdPackageException('top_fits', ['for' => $order->holdsFor()]);
            }

            if (self::onTop((string) $business->getKey())->count() >= $order->top_count) {
                throw new AdPackageException('top_full', ['count' => Display::number($order->top_count)]);
            }

            $row->forceFill(['package_top_until' => $order->ends_at])->saveQuietly();
            self::audit('top_on', $order, $row);

            return $row;
        });
    }

    public static function takeFromTop(Business $business, string $adId): Ad
    {
        return self::locked((string) $business->getKey(), function () use ($business, $adId) {
            $row = self::ad($business, $adId);

            if ($row->package_top_until !== null) {
                $row->forceFill(['package_top_until' => null])->saveQuietly();
                self::audit('top_off', null, $row);
            }

            return $row;
        });
    }

    /** An ad is over (Ad::booted, its row is locked): its place on top is free for another one. */
    public static function stateChanged(Ad $ad): void
    {
        if ($ad->package_top_until !== null && in_array($ad->state, [Ad::SOLD, Ad::CLOSED, Ad::EXPIRED, Ad::REJECTED], true)) {
            $ad->forceFill(['package_top_until' => null])->saveQuietly();
        }
    }

    /** An admin took the package away. Inside AdPackageOrders' own transaction. */
    public static function stopTop(string $businessId): void
    {
        self::onTop($businessId)->update(['package_top_until' => null]);
    }

    // -------------------------------------------------------------- the job

    /**
     * Every ten minutes: orders nobody paid, months that begin, lifts,
     * reminders. One that fails never stops the others.
     *
     * @return array{stale: int, begun: int, lifted: int, warned: int, over: int}
     */
    public static function run(): array
    {
        $done = ['stale' => AdPackageOrders::cancelStale(), 'begun' => 0, 'lifted' => 0, 'warned' => 0, 'over' => 0];
        $most = (int) AdSettings::get('batch');

        foreach (AdPackageOrder::query()->running()->whereNull('begun_at')->orderBy('starts_at')->limit($most)->pluck('business_id', 'id') as $id => $businessId) {
            $done['begun'] += self::safely('begin', (string) $id, fn () => self::locked((string) $businessId, fn () => self::begin(AdPackageOrder::query()->with('category')->lock(self::LOCK)->findOrFail($id))));
        }

        if (self::liftsNow()) {
            foreach (AdPackageOrder::query()->running()->whereNotNull('lift_hours')->with(['category', 'business'])->orderBy('id')->lazyById(200) as $order) {
                $done['lifted'] += $order->business?->status === 'active' ? self::safely('lift', (string) $order->getKey(), fn () => self::lift($order)) : 0;
            }
        }

        return array_replace($done, AdPackageOrders::remind());
    }

    /** Between the two hours of the settings, in Dhaka: nobody looks at ads at night. */
    public static function liftsNow(): bool
    {
        $hour = (int) Carbon::now('Asia/Dhaka')->format('G');

        return $hour >= (int) AdSettings::get('package_lift_from') && $hour < (int) AdSettings::get('package_lift_to');
    }

    /** New months took over from the ones before: the picked ads stay on top, as many as the new ones allow. The business is locked. */
    public static function begin(AdPackageOrder $order): int
    {
        if ($order->begun_at !== null || ! $order->isStanding() || $order->starts_at->isFuture()) {
            return 0;
        }

        $order->forceFill(['begun_at' => now()])->save();
        // Those of the months that ended just when these began.
        $ids = $order->onFitting(Ad::query())->where('ads.business_id', $order->business_id)->whereBetween('ads.package_top_until', [$order->starts_at->copy()->subMinute(), $order->ends_at])
            // Picked since they began, then the ones from before.
            ->orderByDesc('ads.package_top_until')->orderByDesc('ads.listed_at')->orderBy('ads.id')->limit($order->top_count)->pluck('ads.id');
        Ad::query()->where('business_id', $order->business_id)->where('package_top_until', '>=', $order->starts_at->copy()->subMinute())->whereNotIn('id', $ids)->update(['package_top_until' => null]);
        Ad::query()->whereIn('id', $ids)->update(['package_top_until' => $order->ends_at]);

        return 1;
    }

    /** The ads of one business whose time has come, only so many in one run that all have their turn within lift_hours. */
    private static function lift(AdPackageOrder $order): int
    {
        $ads = $order->onFitting(Ad::query()->shown())->where('ads.business_id', $order->business_id)->where(fn (Builder $q) => $q->whereNull('ads.low_until')->orWhere('ads.low_until', '<=', now()));
        $open = max(1, (int) AdSettings::get('package_lift_to') - (int) AdSettings::get('package_lift_from'));
        // Lifts longer apart than a day still have the hours of the days between.
        $hours = $order->lift_hours >= 24 ? $open * intdiv($order->lift_hours, 24) : min($order->lift_hours, $open);
        $turns = max(1, intdiv($hours * 60, self::EVERY));
        $due = (clone $ads)->where('ads.listed_at', '<=', now()->subHours($order->lift_hours));
        $ids = $due->orderBy('ads.listed_at')->orderBy('ads.id')->limit((int) ceil((clone $ads)->count() / $turns))->pluck('ads.id');
        $done = 0;

        foreach ($ids as $id) {
            $done += DB::transaction(function () use ($id, $order) {
                $row = Ad::query()->whereKey($id)->lockForUpdate()->first();

                if ($row === null || $row->business_id !== $order->business_id || $row->listed_at?->gt(now()->subHours($order->lift_hours)) || $row->low_until?->isFuture()) {
                    return 0;
                }

                return AdBoosts::lift($row) ? 1 : 0;
            });
        }

        return $done;
    }

    // -------------------------------------------------------------- inside

    /**
     * One step on the package of a business: nobody else takes one at the same time.
     *
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    public static function locked(string $businessId, Closure $do): mixed
    {
        return DB::transaction(function () use ($businessId, $do) {
            self::lock($businessId);

            return $do();
        });
    }

    public static function lock(string $businessId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ad_packages.'.$businessId]);
    }

    /** An ad of this business that was sent, locked, or 404: a draft is its poster's own. */
    private static function ad(Business $business, string $adId): Ad
    {
        return Ad::query()->sent()->where('business_id', $business->getKey())->whereKey($adId)->with(['category.parent', 'user'])->lockForUpdate()->firstOrFail();
    }

    private static function audit(string $what, ?AdPackageOrder $order, Ad $ad): void
    {
        Audit::record('commerce.ad_package.'.$what, $ad, summary: __('ad_package.audit.'.$what, ['number' => $ad->number], 'bn'), meta: array_filter(['order' => $order?->number]), business: (string) $ad->business_id);
    }

    private static function safely(string $what, string $id, Closure $do): int
    {
        try {
            return (int) $do();
        } catch (Throwable $e) {
            Log::warning('ad_packages.job failed', ['what' => $what, 'order' => $id, 'error' => $e->getMessage()]);

            return 0;
        }
    }
}
