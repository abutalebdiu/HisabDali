<?php

namespace App\Modules\AdReview\Support;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\AdReview\Models\AdReport;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdNotices;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\Access\PlatformRoles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M80.08 What people tell us about an ad: the only writer of ad_reports.
 * Somebody signed in with a proved number reports an ad once. When
 * report_hide different people have told something no admin has looked at,
 * the ad is held: nobody sees it until one decides. Reports that were
 * looked at are closed, so the same ones never hide it a second time.
 * The poster never learns who it was. Added by hand (batch 20).
 */
final class AdReports
{
    public const HELD = 'reports';

    /** @throws AdReviewException own_report, gone, twice, many */
    public static function report(User $user, Ad $ad, string $reason, ?string $note): AdReport
    {
        return DB::transaction(function () use ($user, $ad, $reason, $note) {
            // One at a time for the one who reports: the count of the day.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ad_reports.person.'.$user->getKey()]);
            $row = Ad::query()->whereKey($ad->getKey())->lockForUpdate()->firstOrFail();
            $most = (int) AdSettings::get('reports_per_day');

            throw_if((string) $row->user_id === (string) $user->getKey(), new AdReviewException('own_report', field: 'reason'));
            throw_unless($row->isShown(), new AdReviewException('gone', field: 'reason'));
            throw_if(self::byPerson($row, $user) !== null, new AdReviewException('twice', field: 'reason'));
            throw_if(AdReport::query()->where('user_id', $user->getKey())->where('created_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->count() >= $most, new AdReviewException('many', ['count' => Display::number($most)], 'reason'));

            $report = new AdReport;
            $report->forceFill([
                'ad_id' => $row->getKey(), 'ad_number' => $row->number, 'poster_id' => $row->user_id, 'user_id' => $user->getKey(), 'reason' => $reason, 'note' => $note, 'state' => AdReport::OPEN,
            ])->save();
            Audit::record('market.ad.reported', $row, summary: __('ad_review.audit.reported', ['number' => $row->number], 'bn'), meta: ['reason' => $reason], business: false);

            if (self::openOf($row) >= (int) AdSettings::get('report_hide')) {
                self::hold($row);
            }

            return $report;
        });
    }

    /** What this person told about the ad, or null. */
    public static function byPerson(Ad $ad, User $user): ?AdReport
    {
        return AdReport::query()->where('ad_id', $ad->getKey())->where('user_id', $user->getKey())->first();
    }

    /** Different people whose reports nobody has looked at yet. */
    public static function openOf(Ad $ad): int
    {
        return AdReport::query()->open()->where('ad_id', $ad->getKey())->count();
    }

    /** What is told of this ad is looked at. Called by AdReviews with the ad locked. */
    public static function settle(Ad $ad, string $result, string $adminId): int
    {
        return self::close(AdReport::query()->open()->where('ad_id', $ad->getKey())->lockForUpdate()->get(), $result, $adminId);
    }

    /**
     * Nothing is wrong with it: everybody sees it again.
     *
     * @throws AdReviewException settled, own
     */
    public static function fine(string $number, string $adminId): void
    {
        self::decide($number, $adminId, AdReport::FINE, function (?Ad $ad) use ($number) {
            if ($ad === null || $ad->held_at === null) {
                return;
            }

            $ad->forceFill(['held_at' => null, 'held_why' => null])->save();
            Audit::record('platform.ad.shown_again', $ad, summary: __('ad_review.audit.shown_again', ['number' => $number], 'bn'), business: false);

            if ($ad->state === Ad::LIVE) {
                DB::afterCommit(fn () => AdNotices::tell((string) $ad->user_id, 'ad_review.notice.shown_again', ['number' => $number], $ad->getKey().':again:'.now()->getTimestamp(), route('account.ads.show', $ad, absolute: false)));
            }
        });
    }

    /**
     * The ad goes off. When the person is hidden or shut out as well, that is said with $kind.
     *
     * @param  array{step?: int|null, sure?: bool, hard?: bool}  $ladder
     * @param  array{kind: string, until: CarbonInterface|null}|null  $person
     *
     * @throws AdReviewException settled, own, gone_down, and those of AdReviews and AdSanctions
     */
    public static function down(string $number, ?string $reasonKey, ?string $words, string $adminId, array $ladder = [], ?array $person = null): void
    {
        self::decide($number, $adminId, $person === null ? AdReport::DOWN : AdReport::PERSON, function (?Ad $ad, string $posterId) use ($reasonKey, $words, $adminId, $ladder, $person) {
            // One the poster took back to change it is a draft: no admin reads those.
            $there = $ad !== null && ! $ad->isDraft() && $ad->state !== Ad::REJECTED;

            if ($there) {
                AdReviews::takeDown((string) $ad->getKey(), $reasonKey, $words, $adminId, $ladder);
            } elseif ($person === null || $posterId === '') {
                throw new AdReviewException('gone_down', field: 'reason_key');
            }

            if ($person !== null) {
                AdSanctions::give($posterId, $person['kind'], $person['until'], (string) $words, $ad?->getKey(), $adminId);
            }
        });
    }

    public static function isLate(CarbonInterface $first): bool
    {
        return $first->lt(now()->subHours((int) AdSettings::get('report_hours')));
    }

    /**
     * How often each of these people reported and how often nothing was wrong, of what was looked at.
     *
     * @param  list<string>  $userIds
     * @return array<string, array{told: int, wrong: int}>
     */
    public static function records(array $userIds): array
    {
        return AdReport::query()->whereIn('user_id', array_filter($userIds))->where('state', AdReport::CLOSED)->groupBy('user_id')
            ->selectRaw("user_id, count(*) as told, count(*) filter (where result = 'fine') as wrong")->toBase()->get()
            ->mapWithKeys(fn ($r) => [(string) $r->user_id => ['told' => (int) $r->told, 'wrong' => (int) $r->wrong]])->all();
    }

    /** M01.05: the account goes. What was told about others stays countable without the person and their words. */
    public static function forget(string $userId): void
    {
        AdReport::query()->where('user_id', $userId)->update(['user_id' => null, 'note' => null]);
        AdReport::query()->where('poster_id', $userId)->delete();
        AdSanctions::forget($userId);
    }

    // -------------------------------------------------------------- inside

    /** @param Closure(?Ad, string): void $do @throws AdReviewException settled, own */
    private static function decide(string $number, string $adminId, string $result, Closure $do): void
    {
        DB::transaction(function () use ($number, $adminId, $result, $do) {
            $first = AdReport::query()->where('ad_number', $number)->orderByDesc('created_at')->firstOrFail();
            $posterId = (string) $first->poster_id;

            throw_if($posterId === $adminId, new AdReviewException('own'));
            AdSanctions::lock($posterId);
            $ad = $first->ad_id === null ? null : Ad::query()->whereKey($first->ad_id)->lockForUpdate()->with(['category.parent', 'user'])->first();
            $rows = AdReport::query()->open()->where('ad_number', $number)->lockForUpdate()->get();

            if ($rows->isEmpty()) {
                $last = AdReport::query()->where('ad_number', $number)->whereNotNull('closed_by')->with('closer')->orderByDesc('closed_at')->first();

                throw new AdReviewException('settled', ['name' => (string) ($last?->closer?->name ?? '')]);
            }

            self::close($rows, $result, $adminId);
            $do($ad, $posterId);
            Audit::record('platform.ad.reports_settled', $ad, summary: __('ad_review.audit.settled', ['number' => $number, 'result' => __('ad_review.report.results.'.$result, [], 'bn')], 'bn'),
                meta: ['number' => $number, 'result' => $result, 'reports' => $rows->count()], business: false);
        });
    }

    /** @param Collection<int, AdReport> $rows */
    private static function close(Collection $rows, string $result, string $adminId): int
    {
        foreach ($rows as $row) {
            $row->forceFill(['state' => AdReport::CLOSED, 'result' => $result, 'closed_by' => $adminId, 'closed_at' => now()])->save();

            if ($row->user_id !== null) {
                // That it was looked at; never what was decided about somebody.
                DB::afterCommit(fn () => AdNotices::tell((string) $row->user_id, 'ad_review.notice.looked', ['number' => (string) $row->ad_number], (string) $row->getKey(), route('ads.rules', absolute: false), 'ad.for_buyer'));
            }
        }

        return $rows->count();
    }

    private static function hold(Ad $ad): void
    {
        if ($ad->held_at !== null) {
            return;
        }

        $ad->forceFill(['held_at' => now(), 'held_why' => self::HELD])->save();
        Audit::record('market.ad.held', $ad, summary: __('ad_review.audit.held', ['number' => $ad->number], 'bn'), business: false, actorType: 'system');
        DB::afterCommit(function () use ($ad) {
            $word = $ad->getKey().':held:'.$ad->held_at->getTimestamp();
            AdNotices::tell((string) $ad->user_id, 'ad_review.notice.held', ['number' => (string) $ad->number], $word, route('account.ads.show', $ad, absolute: false));

            foreach (self::admins() as $id) {
                AdNotices::tell($id, 'ad_review.notice.held_admin', ['number' => (string) $ad->number], $word, route('admin.ad_reports.show', $ad->number, absolute: false), 'ad.for_support');
            }
        });
    }

    /** @return list<string> who may decide on reports */
    private static function admins(): array
    {
        $roles = PlatformRoles::rolesFor('admin.ad.review');

        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
    }
}
