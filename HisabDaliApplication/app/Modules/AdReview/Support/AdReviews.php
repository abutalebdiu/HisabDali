<?php

namespace App\Modules\AdReview\Support;

use App\Models\User;
use App\Modules\AdReview\Models\AdDecision;
use App\Modules\AdReview\Models\AdRejectReason;
use App\Modules\AdReview\Models\AdReport;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdNotices;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdSmsSender;
use App\Modules\Classifieds\Support\AdTree;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M80.07 Looking at ads: the only place where one goes live, is sent back to
 * be changed, refused or taken down. Every decision is a row of ad_decisions
 * and of the audit log, and the poster hears it.
 *
 *     Ads::send() → sent(): what the server finds is written down; an ad of a
 *     known person, in a category that allows it, with nothing found, goes
 *     live by itself. All others wait for an admin: approve(), refuse().
 *     takeDown() is for one that was live.
 *
 * Locks: the person first, then the ad (AdSanctions::lock). Added by hand (batch 20).
 */
final class AdReviews
{
    /** The last line of Ads::send(), inside its transaction and with the row locked. */
    public static function sent(Ad $row): void
    {
        $row->loadMissing(['category.parent', 'user']);
        // What was said about the ad as it was before is over; it stays in ad_decisions.
        $row->forceFill(['flags' => AdFlags::of($row), 'admin_reason' => null, 'admin_id' => null])->save();

        if ($row->flags === [] && $row->held_at === null && self::livesAtOnce($row->user, $row->category)) {
            self::live($row, null);
        }
    }

    /** Would a faultless ad of this person go live here by itself? */
    public static function livesAtOnce(User $user, AdCategory $category): bool
    {
        return AdSettings::get('auto_on') && AdTree::autoLive($category) && self::isKnown($user);
    }

    /** So many ads approved by an admin, a proved number, and nothing refused, punished or reported lately. */
    public static function isKnown(User $user): bool
    {
        $id = (string) $user->getKey();
        $since = now()->subDays((int) AdSettings::get('auto_clean_days'));

        return $user->mobile_verified_at !== null
            && AdDecision::query()->where('user_id', $id)->where('what', AdDecision::LIVE)->where('by_machine', false)->distinct()->count('ad_id') >= (int) AdSettings::get('auto_after')
            && ! AdDecision::query()->where('user_id', $id)->whereIn('what', AdDecision::BAD)->where('created_at', '>', $since)->exists()
            && ! AdSanction::query()->where('user_id', $id)->whereNull('lifted_at')->where(fn ($q) => $q->where('from_at', '>', $since)->orWhereNull('until_at')->orWhere('until_at', '>', $since))->exists()
            && ! Ad::query()->where('user_id', $id)->whereNotNull('held_at')->exists();
    }

    /**
     * @param  string|null  $seen  version() of what the admin looked at; when the poster sent it anew meanwhile, nothing is decided
     *
     * @throws AdReviewException decided, changed, own, poster_banned
     */
    public static function approve(string $adId, ?string $adminId, ?string $seen = null): Ad
    {
        return DB::transaction(function () use ($adId, $adminId, $seen) {
            $row = self::waiting($adId, $adminId, $seen);

            if (AdSanction::banOf((string) $row->user_id) !== null) {
                throw new AdReviewException('poster_banned');
            }

            self::live($row, $adminId);

            return $row->refresh();
        });
    }

    /**
     * Sent back to be changed, or refused for good.
     *
     * @param  string  $outcome  AdRejectReason::FIX or REJECT
     * @param  array{step?: int|null, sure?: bool, hard?: bool}  $ladder  the step the admin was shown, the second tick, may this admin hide and shut out
     *
     * @throws AdReviewException decided, changed, own, reason, and those of the ladder
     */
    public static function refuse(string $adId, string $outcome, string $reasonKey, ?string $words, string $adminId, ?string $seen = null, array $ladder = []): Ad
    {
        return DB::transaction(function () use ($adId, $outcome, $reasonKey, $words, $adminId, $seen, $ladder) {
            $row = self::waiting($adId, $adminId, $seen);
            $reason = self::reason($reasonKey);

            // A forbidden thing cannot be put right; for the rest an admin may be harder than the list.
            if ($outcome === AdRejectReason::FIX && $reason->outcome !== AdRejectReason::FIX) {
                throw new AdReviewException('reason_no_fix', field: 'reason_key');
            }

            self::off($row, $outcome === AdRejectReason::FIX ? AdDecision::FIX : AdDecision::REJECTED, $reason, $words, $adminId, $ladder);

            return $row->refresh();
        });
    }

    /**
     * One that is live, or was: off for good, with a reason of the list, own words, or both.
     *
     * @param  array{step?: int|null, sure?: bool, hard?: bool}  $ladder
     *
     * @throws AdReviewException down_already, own, reason, and those of the ladder
     */
    public static function takeDown(string $adId, ?string $reasonKey, ?string $words, string $adminId, array $ladder = []): Ad
    {
        return DB::transaction(function () use ($adId, $reasonKey, $words, $adminId, $ladder) {
            $row = self::locked($adId, $adminId);

            if ($row->state === Ad::REJECTED) {
                throw new AdReviewException('down_already');
            }

            self::off($row, AdDecision::DOWN, $reasonKey === null ? null : self::reason($reasonKey), $words, $adminId, $ladder);

            return $row->refresh();
        });
    }

    /** An admin looked at what the machine let through and leaves it. */
    public static function looked(string $adId, string $adminId): void
    {
        DB::transaction(function () use ($adId, $adminId) {
            $row = self::locked($adId, $adminId);

            if (self::lookedAt($row, $adminId) > 0) {
                Audit::record('platform.ad.looked', $row, summary: __('ad_review.audit.looked', ['number' => $row->number], 'bn'), business: false);
            }
        });
    }

    /** Which sending of the ad this is: goes with the form of the admin. */
    public static function version(Ad $ad): string
    {
        return (string) $ad->submitted_at?->getTimestampMs();
    }

    /** The next one that waits longest, never the admin's own. */
    public static function next(string $adminId): ?Ad
    {
        return Ad::query()->where('state', Ad::REVIEW)->where('user_id', '!=', $adminId)->orderBy('submitted_at')->orderBy('id')->first();
    }

    public static function isLate(Ad $ad): bool
    {
        return $ad->state === Ad::REVIEW && $ad->submitted_at !== null && $ad->submitted_at->lt(now()->subHours((int) AdSettings::get('review_hours')));
    }

    /** "২ ঘণ্টা ৫ মিনিট", "৩ দিন ৪ ঘণ্টা". */
    public static function waited(CarbonInterface $since): string
    {
        $minutes = max(0, intdiv(now()->getTimestamp() - $since->getTimestamp(), 60));
        $parts = $minutes >= 1440 ? ['days' => intdiv($minutes, 1440), 'hours' => intdiv($minutes % 1440, 60)] : ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60];
        $said = collect($parts)->filter()->map(fn (int $n, string $unit) => (string) __('ad_review.wait.'.$unit, ['count' => Display::number($n)]))->join(' ');

        return $said === '' ? (string) __('ad_review.wait.now') : $said;
    }

    /** "২৩-১২-২০২৬ ১৪:৩০" in Dhaka, with the digits of the reader. */
    public static function day(CarbonInterface $at, string $locale, string $format = 'd-m-Y H:i'): string
    {
        $text = Carbon::instance($at)->timezone('Asia/Dhaka')->format($format);

        return $locale === 'en' ? $text : strtr($text, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    // -------------------------------------------------------------- inside

    /** @throws AdReviewException own */
    private static function locked(string $adId, ?string $adminId): Ad
    {
        $userId = (string) Ad::query()->sent()->whereKey($adId)->firstOrFail(['id', 'user_id'])->user_id;

        if ($adminId !== null && $adminId === $userId) {
            throw new AdReviewException('own');
        }

        AdSanctions::lock($userId);

        return Ad::query()->sent()->whereKey($adId)->lockForUpdate()->with(['category.parent', 'user'])->firstOrFail();
    }

    /** @throws AdReviewException decided, changed, own */
    private static function waiting(string $adId, ?string $adminId, ?string $seen): Ad
    {
        $row = self::locked($adId, $adminId);

        if ($row->state !== Ad::REVIEW) {
            // Two admins at once: the second one hears who was first.
            $last = AdDecision::query()->where('ad_id', $row->getKey())->with('admin')->orderByDesc('created_at')->orderByDesc('id')->first();

            throw new AdReviewException($last?->admin === null ? 'moved_on' : 'decided', ['name' => (string) $last?->admin?->name, 'state' => (string) __('classifieds.states.'.$row->state), 'number' => (string) $row->number]);
        }

        if ($seen !== null && $seen !== self::version($row)) {
            throw new AdReviewException('changed');
        }

        return $row;
    }

    /** @throws AdReviewException reason */
    private static function reason(string $key): AdRejectReason
    {
        return AdRejectReason::query()->active()->where('key', $key)->first() ?? throw new AdReviewException('reason', field: 'reason_key');
    }

    /**
     * It goes live. One that was changed and approved again within its days
     * keeps its last day and its place in the list; new days begin only when
     * there were none or they are over.
     */
    private static function live(Ad $row, ?string $adminId): void
    {
        $fresh = $row->expires_at === null || $row->expires_at->isPast();
        $row->forceFill([
            'state' => Ad::LIVE, 'live_at' => now(), 'reviewed_at' => now(), 'admin_id' => $adminId, 'admin_reason' => null, 'reason_key' => null, 'closed_at' => null,
            'listed_at' => $fresh || $row->listed_at === null ? now() : $row->listed_at,
            'expires_at' => $fresh ? now()->addDays(AdTree::lifeDays($row->category)) : $row->expires_at,
            'warned_at' => $fresh ? null : $row->warned_at,
            'held_at' => null, 'held_why' => null, 'low_until' => AdSanctions::lowUntil((string) $row->user_id),
        ])->save();
        // An admin who lets it through has looked at what people reported as well.
        $adminId === null || AdReports::settle($row, AdReport::FINE, $adminId);
        $decision = self::write($row, AdDecision::LIVE, null, null, $adminId);
        Audit::record($adminId === null ? 'market.ad.live_by_itself' : 'platform.ad.approved', $row, summary: __('ad_review.audit.'.($adminId === null ? 'by_itself' : 'approved'), ['number' => $row->number], 'bn'),
            changes: ['state' => [Ad::REVIEW, Ad::LIVE]], business: false, actorType: $adminId === null ? 'system' : null);
        $locale = $row->user->locale === 'en' ? 'en' : 'bn';
        $values = ['number' => (string) $row->number, 'date' => self::day($row->expires_at, $locale, 'd-m-Y')];
        DB::afterCommit(function () use ($row, $decision, $values) {
            AdNotices::tell((string) $row->user_id, 'ad_review.notice.live', $values, (string) $decision->getKey(), route('account.ads.show', $row, absolute: false));
            AdSmsSender::queue($row->user, 'live', 'ad_review.sms.live', $values, (string) $decision->getKey(), $row);
        });
    }

    /** @param array{step?: int|null, sure?: bool, hard?: bool} $ladder */
    private static function off(Ad $row, string $what, ?AdRejectReason $reason, ?string $words, string $adminId, array $ladder): void
    {
        $words = trim((string) $words) === '' ? null : mb_substr(trim((string) $words), 0, 400);

        if ($reason === null && $words === null) {
            throw new AdReviewException('reason', field: 'reason_key');
        }

        $locale = $row->user->locale === 'en' ? 'en' : 'bn';
        $why = collect([$reason?->label($locale), $words])->filter()->join('. ');
        $before = $row->state;
        $step = $reason !== null && $reason->starts_ladder && $what !== AdDecision::FIX ? self::mayStep((string) $row->user_id, $ladder) : null;

        $row->forceFill([
            'state' => $what === AdDecision::FIX ? Ad::FIX : Ad::REJECTED, 'reviewed_at' => now(), 'admin_id' => $adminId, 'admin_reason' => $why, 'reason_key' => $reason?->key,
            'closed_at' => $what === AdDecision::FIX ? $row->closed_at : now(), 'held_at' => null, 'held_why' => null,
        ])->save();
        AdReports::settle($row, AdReport::DOWN, $adminId);
        self::lookedAt($row, $adminId);
        $decision = self::write($row, $what, $reason, $words, $adminId);
        Audit::record('platform.ad.'.['fix' => 'sent_back', 'rejected' => 'refused', 'down' => 'taken_down'][$what], $row, summary: __('ad_review.audit.'.$what, ['number' => $row->number], 'bn'),
            changes: ['state' => [$before, $row->state]], meta: ['reason' => $why, 'reason_key' => $reason?->key], business: false);

        if ($step !== null) {
            [$kind, $until] = AdSanctions::step($step);
            AdSanctions::give((string) $row->user_id, $kind, $until, $why, (string) $row->getKey(), $adminId, $step);
        }

        DB::afterCommit(function () use ($row, $what, $why, $reason, $words, $locale, $decision) {
            $id = (string) $decision->getKey();
            AdNotices::tell((string) $row->user_id, 'ad_review.notice.'.$what, ['number' => (string) $row->number, 'reason' => (string) preg_replace('/[\s।.]+$/u', '', $why), 'todo' => (string) $reason?->todo($locale)], $id, route('account.ads.show', $row, absolute: false));
            AdSmsSender::queue($row->user, 'fix', 'ad_review.sms.'.($what === AdDecision::FIX ? 'fix' : 'off'), ['number' => (string) $row->number, 'reason' => $reason?->label($locale) ?? mb_strimwidth((string) $words, 0, 60, '…')], $id, $row);
        });
    }

    /**
     * The step of the ladder that comes now, when the admin saw it and may give it.
     *
     * @param  array{step?: int|null, sure?: bool, hard?: bool}  $ladder
     *
     * @throws AdReviewException step_moved, step_right, step_sure
     */
    private static function mayStep(string $userId, array $ladder): int
    {
        $step = AdSanctions::nextStep($userId);

        return match (true) {
            ($ladder['step'] ?? null) !== $step => throw new AdReviewException('step_moved', ['step' => AdSanctions::stepWords($step)], 'reason_key'),
            AdSanctions::isHard($step) && ! ($ladder['hard'] ?? false) => throw new AdReviewException('step_right', ['step' => AdSanctions::stepWords($step)], 'reason_key'),
            $step === AdSanctions::STEPS && ! ($ladder['sure'] ?? false) => throw new AdReviewException('step_sure', ['step' => AdSanctions::stepWords($step)], 'sure'),
            default => $step,
        };
    }

    private static function lookedAt(Ad $row, string $adminId): int
    {
        return AdDecision::query()->toLook()->where('ad_id', $row->getKey())->update(['looked_at' => now(), 'looked_by' => $adminId]);
    }

    private static function write(Ad $row, string $what, ?AdRejectReason $reason, ?string $words, ?string $adminId): AdDecision
    {
        $decision = new AdDecision;
        $decision->forceFill([
            'ad_id' => $row->getKey(), 'user_id' => $row->user_id, 'what' => $what, 'by_machine' => $adminId === null, 'admin_id' => $adminId,
            'reason_key' => $reason?->key, 'words' => $words, 'flags' => (array) $row->flags, 'created_at' => now(),
        ])->save();

        return $decision;
    }
}
