<?php

namespace App\Modules\AdBoosts\Support;

use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdException;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\SafeDeals\Support\SafeDealAds;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M80.09 What happens to an ad after it went live, by its poster or by the
 * days. Writes ads beside Ads (which makes, changes, sends and closes them):
 *
 *  - sold():  with the sum when the poster wants to say it; the ad is off the
 *             pages and gives its free place back;
 *  - renew(): once in renew_days for nothing: on top of the list again. The
 *             last day does not move, else an ad would stay for ever unseen
 *             by an admin;
 *  - again(): one that is over is given again with one press: the same ad
 *             with its number, pictures and figures, checked again like every
 *             other, with new days once the old ones are over. What is
 *             missing by now (a free place, a field) leaves it as a draft;
 *  - run():   the job: warns before the last day, ends those whose days are over.
 *
 * Added by hand (batch 20).
 */
final class AdLife
{
    public const SELLABLE = [Ad::LIVE, Ad::EXPIRED, Ad::CLOSED];

    public const AGAIN = [Ad::EXPIRED, Ad::CLOSED, Ad::SOLD];

    /** @throws AdBoostException moved_on */
    public static function sold(Ad $ad, ?int $paisa): Ad
    {
        return self::move($ad, self::SELLABLE, function (Ad $row) use ($paisa) {
            // M80.18 (batch 48): not beside a safe deal that has it; the deal itself is over when it calls this.
            SafeDealAds::isTaken((string) $row->getKey()) && throw new AdBoostException('reserved');
            $row->forceFill(['state' => Ad::SOLD, 'sold_at' => now(), 'sold_paisa' => $paisa, 'closed_at' => now()]);
            Ads::touch($row);
            // The sum stays out of the log: it is the poster's own matter.
            Audit::record('market.ad.sold', $row, summary: __('ad_boosts.audit.sold', ['number' => $row->number], 'bn'), business: false);
        });
    }

    /** @throws AdBoostException moved_on, renew_off, renew_wait, renew_held */
    public static function renew(Ad $ad): Ad
    {
        return self::move($ad, [Ad::LIVE], function (Ad $row) {
            if (! AdSettings::get('renew_on')) {
                throw new AdBoostException('renew_off');
            }

            if (! $row->isShown() || $row->low_until?->isFuture()) {
                throw new AdBoostException('renew_held');
            }

            if (($next = self::nextRenewal($row))->isFuture()) {
                throw new AdBoostException('renew_wait', ['date' => self::moment($next)]);
            }

            $row->forceFill(['listed_at' => now(), 'renewed_at' => now()]);
            Ads::touch($row);
            Audit::record('market.ad.renewed', $row, summary: __('ad_boosts.audit.renewed', ['number' => $row->number], 'bn'), business: false);
        });
    }

    /** From when the ad may be renewed: so many days after the last time, or after it went live. */
    public static function nextRenewal(Ad $ad): Carbon
    {
        // Changing an ad gives it a new live_at and leaves its place; a paid lift the other way round: the older one is when it really began.
        $since = $ad->live_at === null || ($ad->listed_at !== null && $ad->listed_at->lt($ad->live_at)) ? $ad->listed_at : $ad->live_at;
        $last = $ad->renewed_at !== null && ($since === null || $ad->renewed_at->gt($since)) ? $ad->renewed_at : $since;

        return ($last ?? now())->copy()->addDays((int) AdSettings::get('renew_days'));
    }

    /**
     * @return string|null null when it was sent; else why it is a draft now, ready to show
     *
     * @throws AdBoostException moved_on
     * @throws AdException closed, minor, banned
     */
    public static function again(Ad $ad, User $user): ?string
    {
        if (($why = Ads::whyNot($user)) !== null) {
            throw new AdException($why);
        }

        $row = self::take($ad);

        if ((int) $row->rules_version !== (int) AdSettings::get('rules_version')) {
            // The rules are new since the poster agreed to them.
            return (string) __('ad_boosts.errors.new_rules');
        }

        try {
            Ads::send($row, $user);
        } catch (AdException $e) {
            return $e->userMessage();
        }

        return null;
    }

    /** One that is over becomes a draft again, to be sent anew. @throws AdBoostException moved_on */
    public static function take(Ad $ad): Ad
    {
        return self::move($ad, self::AGAIN, function (Ad $row) {
            // M80.18 (batch 48): not while a safe deal has it, also when its days are over: what the buyer paid for stays as it was.
            SafeDealAds::isTaken((string) $row->getKey()) && throw new AdBoostException('reserved');
            // One that was closed or sold gave its free place back; one whose days are over still has it, if it is so new.
            $gone = $row->state === Ad::EXPIRED ? [] : ['counted_at' => null, 'counted_group' => null];
            $row->forceFill($gone + ['state' => Ad::DRAFT, 'live_at' => null, 'closed_at' => null, 'sold_at' => null, 'sold_paisa' => null]);
            Ads::touch($row);
            Audit::record('market.ad.again', $row, summary: __('ad_boosts.audit.again', ['number' => $row->number], 'bn'), business: false);
        });
    }

    /**
     * The job, every ten minutes; it also moves the paid orders on.
     *
     * @return array{warned: int, ended: int, stale: int, started: int, back: int, over: int}
     */
    public static function run(): array
    {
        $done = ['warned' => 0, 'ended' => 0];
        $most = (int) AdSettings::get('batch');
        $warn = (int) AdSettings::get('warn_days');
        $lists = [
            'ended' => Ad::query()->where('state', Ad::LIVE)->where('expires_at', '<=', now()),
            // An old warning was about earlier days when it lies further back than this one's time to warn.
            'warned' => Ad::query()->live()->where('expires_at', '<=', now()->addDays($warn))->where(fn ($q) => $q->whereNull('warned_at')->orWhereRaw("warned_at < expires_at - (? * interval '1 day')", [$warn + 1])),
        ];

        foreach ($lists as $what => $query) {
            foreach ($query->orderBy('expires_at')->limit($most)->pluck('id') as $id) {
                try {
                    $done[$what] += DB::transaction(function () use ($id, $what) {
                        $row = Ad::query()->whereKey($id)->where('state', Ad::LIVE)->with('user')->lockForUpdate()->first();

                        if ($row === null || ($what === 'ended') !== ! $row->isLive()) {
                            return 0;
                        }

                        $row->forceFill($what === 'ended' ? ['state' => Ad::EXPIRED] : ['warned_at' => now()])->save();
                        AdBoostNotices::ad($row, $what === 'ended' ? 'expired' : 'expiring');

                        return 1;
                    });
                } catch (Throwable $e) {
                    Log::warning('ad_life.job failed', ['ad' => (string) $id, 'what' => $what, 'error' => $e->getMessage()]);
                }
            }
        }

        return $done + ['stale' => AdOrders::cancelStale()] + AdBoosts::run();
    }

    /** Days an ad still has, for the poster's own pages; null when it has none. */
    public static function daysLeft(Ad $ad): ?int
    {
        return $ad->isLive() && $ad->expires_at !== null ? (int) ceil(now()->diffInSeconds($ad->expires_at) / 86400) : null;
    }

    /** All ads of this person are off the pages now (hidden or shut out). */
    public static function isHidden(User $user): bool
    {
        return AdSanction::query()->running()->where('user_id', $user->getKey())->whereIn('kind', [AdSanction::HIDDEN, AdSanction::BANNED])->exists();
    }

    /** @param list<string> $from */
    private static function move(Ad $ad, array $from, Closure $do): Ad
    {
        return DB::transaction(function () use ($ad, $from, $do) {
            $row = Ad::query()->whereKey($ad->getKey())->lockForUpdate()->with('category.parent')->firstOrFail();

            if (! in_array($row->state, $from, true)) {
                throw new AdBoostException('moved_on');
            }

            $do($row);

            return $row->refresh();
        });
    }

    private static function moment(Carbon $at): string
    {
        return Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
    }
}
