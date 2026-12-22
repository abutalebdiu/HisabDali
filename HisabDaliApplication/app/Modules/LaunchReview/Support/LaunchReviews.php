<?php

namespace App\Modules\LaunchReview\Support;

use App\Modules\LaunchReview\Models\LaunchFinding;
use App\Modules\LaunchReview\Models\LaunchPoint;
use App\Modules\LaunchReview\Models\LaunchReview;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M26.05 The only writer of the reviews and their points. A review is
 * passed when the server looked within a day, every point was ticked by a
 * person, no critical or high finding is open and two different admins
 * signed. It counts for valid_days; while a critical or high finding is
 * open it does not count, and a critical one ends it. Added by hand (batch 18).
 */
final class LaunchReviews
{
    /** The one being worked on, or the one that counts; null = never begun or all over. */
    public static function running(): ?LaunchReview
    {
        return LaunchReview::query()->whereNull('ended_at')->where(fn ($q) => $q->whereNull('passed_at')->orWhere('valid_until', '>', now()))
            ->orderByRaw('passed_at IS NOT NULL')->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    public static function passed(): ?LaunchReview
    {
        return LaunchReview::query()->whereNull('ended_at')->whereNotNull('passed_at')->where('valid_until', '>', now())->orderByDesc('passed_at')->first();
    }

    /** May the shop be opened to everybody. */
    public static function passes(): bool
    {
        return self::passed() !== null && ! LaunchFinding::query()->stillOpen()->grave()->exists();
    }

    /** @throws LaunchException running */
    public static function start(string $userId): LaunchReview
    {
        $review = DB::transaction(function () use ($userId) {
            self::lock();

            if (LaunchReview::query()->whereNull('ended_at')->whereNull('passed_at')->exists()) {
                throw new LaunchException('running');
            }

            $review = new LaunchReview;
            $review->forceFill(['started_by' => $userId])->save();
            Audit::record('platform.launch_review.started', $review, summary: __('launch_review.audit.started', [], 'bn'), business: false);

            return $review;
        });
        self::check($userId);

        return $review->refresh();
    }

    /** The server looks at everything once more. @throws LaunchException none */
    public static function check(?string $userId): LaunchReview
    {
        // Outside the transaction: comparing passwords takes some seconds.
        $checks = LaunchChecks::all();

        return DB::transaction(function () use ($checks, $userId) {
            self::lock();
            $review = self::running() ?? throw new LaunchException('none');
            $review->forceFill(['checks' => $checks, 'checked_at' => now()])->save();
            $new = LaunchFindings::sync($review, $checks);
            self::found($new);
            Audit::record('platform.launch_review.checked', $review, summary: __('launch_review.audit.checked', ['count' => count(array_filter($checks, fn (array $c) => ! $c['ok']))], 'bn'),
                meta: ['bad' => array_column(array_filter($checks, fn (array $c) => ! $c['ok']), 'key')], business: false, actorType: $userId === null ? 'system' : null);

            return $review->refresh();
        });
    }

    /** @throws LaunchException none, passed */
    public static function point(string $point, bool $ok, string $note, string $userId): LaunchPoint
    {
        return DB::transaction(function () use ($point, $ok, $note, $userId) {
            self::lock();
            $review = self::openOrFail();
            $row = $review->points()->where('point', $point)->first() ?? new LaunchPoint;
            $row->forceFill(['launch_review_id' => $review->getKey(), 'point' => $point, 'ok' => $ok, 'note' => $note, 'user_id' => $userId, 'seen_at' => now()])->save();
            // Whoever signed did not see this.
            self::unsign($review);
            Audit::record('platform.launch_review.point', $review, summary: __('launch_review.audit.point', ['point' => __('launch_review.points.'.$point.'.title', [], 'bn')], 'bn'), meta: ['ok' => $ok, 'note' => $note], business: false);

            return $row;
        });
    }

    /** What stands in the way of a signature. @return list<array{0: string, 1: int}> key of launch_review.missing and how many */
    public static function missing(LaunchReview $review): array
    {
        $done = $review->points()->where('ok', true)->pluck('point')->all();
        $open = LaunchFinding::query()->stillOpen();

        return array_values(array_filter([
            ['check', $review->checked_at === null || $review->checked_at->lt(now()->subHours((int) LaunchSettings::get('fresh_hours'))) ? 1 : 0],
            ['points', count(array_diff(LaunchChecks::points(), $done))],
            ['grave', (clone $open)->grave()->count()],
            // The small ones may stay open, but somebody has to have them.
            ['owner', (clone $open)->whereNull('owner_id')->count()],
        ], fn (array $m) => $m[1] > 0));
    }

    /** The first and then the second signature. @throws LaunchException none, passed, not_ready, same */
    public static function sign(string $userId): LaunchReview
    {
        return DB::transaction(function () use ($userId) {
            self::lock();
            $review = self::openOrFail();

            if (self::missing($review) !== []) {
                throw new LaunchException('not_ready');
            }

            if ($review->sign1_at === null || $review->sign1_by === null) {
                $review->forceFill(['sign1_by' => $userId, 'sign1_at' => now()])->save();
                Audit::record('platform.launch_review.signed', $review, summary: __('launch_review.audit.signed', [], 'bn'), business: false);
                LaunchNotices::second($userId);

                return $review;
            }

            if ((string) $review->sign1_by === $userId) {
                throw new LaunchException('same');
            }

            LaunchReview::query()->whereNull('ended_at')->whereNotNull('passed_at')->update(['ended_at' => now(), 'ended_why' => 'newer', 'updated_at' => now()]);
            $review->forceFill(['sign2_by' => $userId, 'sign2_at' => now(), 'passed_at' => now(), 'valid_until' => now()->addDays((int) LaunchSettings::get('valid_days'))])->save();
            Audit::record('platform.launch_review.passed', $review, summary: __('launch_review.audit.passed', [], 'bn'), meta: ['valid_until' => $review->valid_until->toDateString()], business: false);

            return $review;
        });
    }

    /** @throws LaunchException none */
    public static function end(string $note, string $userId): void
    {
        DB::transaction(function () use ($note) {
            self::lock();
            self::stop(self::running() ?? throw new LaunchException('none'), 'hand', $note);
        });
    }

    /**
     * New findings: with a critical or high one a half signed review starts signing again, and a critical one ends a passed review.
     *
     * @internal only LaunchFindings and check(), inside their transaction
     *
     * @param  list<LaunchFinding>  $new
     */
    public static function found(array $new): void
    {
        $grave = array_values(array_filter($new, fn (LaunchFinding $f) => $f->isGrave()));

        if ($grave === []) {
            return;
        }

        LaunchReview::query()->whereNull('ended_at')->whereNull('passed_at')->get()->each(fn (LaunchReview $r) => self::unsign($r));
        $passed = self::passed();

        if ($passed === null) {
            return;
        }

        if (array_filter($grave, fn (LaunchFinding $f) => $f->severity === 'critical') !== []) {
            self::stop($passed, 'finding', null);
        }

        LaunchNotices::grave($grave[0], count($grave));
    }

    /** One writer at a time; held until the end of the transaction. */
    public static function lock(): void
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('launch_reviews'))");
    }

    /**
     * Daily, and only where there are real people: looks again while a passed review counts, and tells who has to do something.
     * Returns how many notices went out.
     */
    public static function daily(): int
    {
        if (! app()->isProduction()) {
            return 0;
        }

        $sent = 0;

        if (self::passed() !== null) {
            self::check(null);
        }

        $passed = self::passed();
        $left = $passed === null ? null : (int) ceil(now()->diffInHours($passed->valid_until, false) / 24);

        if ($left !== null && in_array($left, (array) LaunchSettings::get('remind_days'), true)) {
            LaunchNotices::ends($passed, $left);
            $sent++;
        }

        $today = now('Asia/Dhaka')->toDateString();

        foreach (LaunchFinding::query()->stillOpen()->whereNotNull('owner_id')->where('due_on', '<=', $today)->worstFirst()->get()->groupBy('owner_id') as $owner => $rows) {
            LaunchNotices::late((string) $owner, $rows->count(), $today);
            $sent++;
        }

        return $sent;
    }

    // -------------------------------------------------------------- inside

    private static function openOrFail(): LaunchReview
    {
        $review = self::running() ?? throw new LaunchException('none');

        return $review->passed_at === null ? $review : throw new LaunchException('passed');
    }

    private static function unsign(LaunchReview $review): void
    {
        if ($review->sign1_at !== null) {
            $review->forceFill(['sign1_by' => null, 'sign1_at' => null])->save();
        }
    }

    private static function stop(LaunchReview $review, string $why, ?string $note): void
    {
        $review->forceFill(['ended_at' => now(), 'ended_why' => $why, 'ended_note' => $note])->save();
        Audit::record('platform.launch_review.ended', $review, summary: __('launch_review.audit.ended', [], 'bn'), meta: array_filter(['why' => $why, 'reason' => $note]), business: false);
    }
}
