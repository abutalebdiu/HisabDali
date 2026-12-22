<?php

namespace App\Modules\AdReview\Support;

use App\Models\User;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdNotices;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M80.08 What happens to people who do not keep the rules of ads: their ads
 * stand last (low), are not shown (hidden), or they are shut out of ads
 * (banned), for a time or until an admin lifts it. The only writer of
 * ad_sanctions and of ads.low_until. Only an admin gives one, never a job.
 *
 * The ladder (Plan 07 §7) goes up one step each time an admin refuses an ad
 * with a reason marked "starts_ladder"; a step is forgotten after
 * ladder_months, and one that was lifted never counts.
 *
 * Whoever changes something about a person here takes the person's lock
 * first, then the ad. Added by hand (batch 20).
 */
final class AdSanctions
{
    public const STEPS = 4;

    /** Kinds an admin gives by hand; "low" comes only from the ladder. */
    public const BY_HAND = [AdSanction::HIDDEN, AdSanction::BANNED];

    /**
     * @param  CarbonInterface|null  $until  null: until it is lifted (never for "low")
     *
     * @throws AdReviewException own_person, already
     */
    public static function give(string $userId, string $kind, ?CarbonInterface $until, string $reason, ?string $adId, ?string $adminId, ?int $step = null): AdSanction
    {
        return DB::transaction(function () use ($userId, $kind, $until, $reason, $adId, $adminId, $step) {
            if ($adminId !== null && $adminId === $userId) {
                throw new AdReviewException('own_person', field: 'kind');
            }

            self::lock($userId);
            $user = User::query()->findOrFail($userId);

            if ($step === null && AdSanction::query()->running()->where('user_id', $userId)->where('kind', $kind)->whereNull('step')->exists()) {
                throw new AdReviewException('already', ['kind' => (string) __('ad_review.kinds.'.$kind)], 'kind');
            }

            $row = new AdSanction;
            $row->forceFill([
                'user_id' => $userId, 'kind' => $kind, 'step' => $step, 'reason' => mb_substr(trim($reason), 0, 500), 'ad_id' => $adId,
                'from_at' => now(), 'until_at' => $until, 'created_by' => $adminId,
            ])->save();
            self::lower($userId);
            Audit::record('platform.ad.person_'.$kind, $user, summary: __('ad_review.audit.'.$kind, ['name' => $user->name], 'bn'),
                meta: ['reason' => $row->reason, 'step' => $step, 'until' => $until?->toIso8601String()], business: false);
            DB::afterCommit(fn () => self::tell($row, $user, $kind));

            return $row;
        });
    }

    /** @throws AdReviewException not_running, own_person */
    public static function lift(string $id, string $reason, ?string $adminId): AdSanction
    {
        return DB::transaction(function () use ($id, $reason, $adminId) {
            $userId = (string) AdSanction::query()->findOrFail($id)->user_id;

            if ($adminId !== null && $adminId === $userId) {
                throw new AdReviewException('own_person', field: 'reason');
            }

            self::lock($userId);
            $row = AdSanction::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (! $row->isRunning()) {
                throw new AdReviewException('not_running', field: 'reason');
            }

            $user = User::query()->findOrFail($userId);
            $row->forceFill(['lifted_at' => now(), 'lifted_by' => $adminId, 'lift_reason' => mb_substr(trim($reason), 0, 500)])->save();
            self::lower($userId);
            Audit::record('platform.ad.person_lifted', $user, summary: __('ad_review.audit.lifted', ['name' => $user->name], 'bn'), meta: ['reason' => $row->lift_reason, 'kind' => $row->kind], business: false);
            DB::afterCommit(fn () => self::tell($row, $user, 'lifted'));

            return $row;
        });
    }

    /** The step of the ladder this person stands before: 1 to 4. */
    public static function nextStep(string $userId): int
    {
        $last = (int) AdSanction::query()->where('user_id', $userId)->whereNotNull('step')->whereNull('lifted_at')->where('from_at', '>', now()->subMonthsNoOverflow((int) AdSettings::get('ladder_months')))->max('step');

        return min(self::STEPS, $last + 1);
    }

    /** @return array{0: string, 1: Carbon} kind, until when */
    public static function step(int $step): array
    {
        return match ($step) {
            1 => [AdSanction::LOW, now()->addHours((int) AdSettings::get('low_hours'))],
            2 => [AdSanction::LOW, now()->addDays((int) AdSettings::get('low_days'))],
            3 => [AdSanction::HIDDEN, now()->addDays((int) AdSettings::get('hide_days'))],
            default => [AdSanction::BANNED, now()->addDays((int) AdSettings::get('ban_days'))],
        };
    }

    /** "ধাপ ৩: এঁর সব বিজ্ঞাপন ৭ দিন লুকানো থাকবে". */
    public static function stepWords(int $step): string
    {
        $key = ['1' => 'low_hours', '2' => 'low_days', '3' => 'hide_days', '4' => 'ban_days'][(string) $step];

        return (string) __('ad_review.ladder.'.$step, ['time' => Display::number((int) AdSettings::get($key))]);
    }

    /** From step 3 on it is hiding or shutting out: that needs admin.ad.sanction. */
    public static function isHard(int $step): bool
    {
        return $step >= 3;
    }

    /** What holds for this person now, the hardest first. @return Collection<int, AdSanction> */
    public static function running(string $userId): Collection
    {
        return AdSanction::query()->running()->where('user_id', $userId)->orderByRaw("case kind when 'banned' then 0 when 'hidden' then 1 else 2 end")->orderByRaw('until_at DESC NULLS FIRST')->get();
    }

    /** Until when ads of this person stand last, or null. */
    public static function lowUntil(string $userId): ?Carbon
    {
        $until = AdSanction::query()->running()->where('user_id', $userId)->where('kind', AdSanction::LOW)->max('until_at');

        return $until === null ? null : Carbon::parse($until);
    }

    /** One at a time for each person; inside a transaction and before any lock of an ad. */
    public static function lock(string $userId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ads.person.'.$userId]);
    }

    /** M01.05: the account goes. */
    public static function forget(string $userId): void
    {
        AdSanction::query()->where('user_id', $userId)->delete();
    }

    // -------------------------------------------------------------- inside

    /** All ads of the person stand last as long as the longest "low" that runs. */
    private static function lower(string $userId): void
    {
        Ad::query()->where('user_id', $userId)->update(['low_until' => self::lowUntil($userId)]);
    }

    private static function tell(AdSanction $row, User $user, string $what): void
    {
        $locale = $user->locale === 'en' ? 'en' : 'bn';
        $until = $row->until_at === null ? (string) __('ad_review.no_end', [], $locale) : AdReviews::day($row->until_at, $locale);
        AdNotices::tell((string) $user->getKey(), 'ad_review.notice.'.$what, ['until' => $until, 'reason' => $row->reason], $row->getKey().':'.$what, route('account.ads', absolute: false));
    }
}
