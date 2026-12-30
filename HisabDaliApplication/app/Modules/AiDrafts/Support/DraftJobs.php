<?php

namespace App\Modules\AiDrafts\Support;

use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiReviewItem;
use App\Modules\Operations\Models\JobRun;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The scheduled jobs of M36.02 and M36.08. Added by hand. Register in
 * routes/console.php (batch report, SHARED CHANGES):
 *
 *   hourly        closeStale()  open drafts past draft_ttl_hours → timeout;
 *                               module off → module_off; consent gone → consent_withdrawn
 *   daily 02:30   quality()     BR-M36.08-01 measures of the last window_days, stored in
 *                               job_runs.counts, and the alerts of BR-M36.08-03
 *   daily 03:00   retention()   text, answer and card of drafts older than log_days cleared;
 *                               pending review items of those drafts → expired; photos of
 *                               drafts nobody saved deleted (M36.03, photo.unused_keep_days)
 *   Monday 04:00  ReviewSampler::run()
 *
 * STAND-IN for NTF-37 (platform alerts): an alert is an audit event
 * "ai.assistant.quality.alert" (no business) and a log warning. The job
 * never switches AI off or changes a rollout (FR-M36.08-05).
 */
final class DraftJobs
{
    public static function closeStale(): array
    {
        return self::logged('ai.draft_close', fn () => EntryDrafts::closeStale());
    }

    /** @return array the measures and the alerts raised */
    public static function quality(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Dhaka');

        return self::logged('ai.quality_daily', function () use ($now) {
            $days = (int) AiDraftSettings::get('quality.window_days');
            $from = $now->subDays($days)->startOfDay();
            $to = $now->subDay()->startOfDay();
            // Words and photos are watched apart: a photo takes longer and is changed more often.
            $m = QualityMeasures::compute($from, $to, ['not_mode' => 'photo'], $now);
            $photos = QualityMeasures::compute($from, $to, ['mode' => 'photo'], $now);
            $alerts = [...self::alerts($m, $now, ['not_mode' => 'photo']), ...self::alerts($photos, $now, ['mode' => 'photo'])];

            foreach ($alerts as $alert) {
                Audit::record('ai.assistant.quality.alert', null, summary: __('ai_quality.alerts.'.$alert['key'], $alert['params'], 'bn'),
                    meta: $alert, business: false, actorType: 'system');
                Log::warning('ai.assistant quality alert', $alert);
            }

            return [
                'period' => $m['period'],
                'measures' => array_intersect_key($m, array_flip(['U', 'E', 'X', 'X_cm', 'X_w', 'A', 'P', 'F', 'C', 'D', 'unchanged_rate', 'edited_rate',
                    'discard_rate', 'wrong_rate', 'abandon_rate', 'question_rate', 'failure_rate', 'cost_per_confirmed_paisa', 'latency_p50', 'latency_p90'])),
                'photos' => array_intersect_key($photos, array_flip(['U', 'E', 'X', 'A', 'P', 'F', 'C', 'D', 'unchanged_rate', 'failure_rate', 'cost_paisa', 'latency_p90'])),
                'alerts' => array_map(fn ($a) => $a['key'].($a['mode'] === null ? '' : '.'.$a['mode']), $alerts),
            ];
        });
    }

    /**
     * BR-M36.08-03 alerts. $filters: the same ones $m was counted with, for
     * the last day's speed; photos have their own time target (M36.03).
     *
     * @return list<array{key: string, params: array, mode: ?string}>
     */
    public static function alerts(array $m, CarbonImmutable $now, array $filters = []): array
    {
        $photo = ($filters['mode'] ?? null) === 'photo';
        $target = (int) AiDraftSettings::get($photo ? 'photo.target_ms' : 'quality.target_ms');
        $min = (int) AiDraftSettings::get('quality.min_sample');
        $alerts = [];

        if ($m['D'] >= $min && $m['unchanged_rate'] !== null && (float) $m['unchanged_rate'] < (float) AiDraftSettings::get('quality.min_unchanged_rate')) {
            $alerts[] = ['key' => 'unchanged_low', 'params' => ['rate' => $m['unchanged_rate'], 'min' => (string) AiDraftSettings::get('quality.min_unchanged_rate')]];
        }

        if ($m['C'] >= $min && $m['failure_rate'] !== null && (float) $m['failure_rate'] > (float) AiDraftSettings::get('quality.max_failure_rate')) {
            $alerts[] = ['key' => 'failure_high', 'params' => ['rate' => $m['failure_rate'], 'max' => (string) AiDraftSettings::get('quality.max_failure_rate')]];
        }

        // Canary: every version other than the one with most decided drafts, against it.
        $versions = array_filter($m['by_version'] ?? [], fn ($v) => $v['D'] >= $min && $v['unchanged_rate'] !== null);
        if (count($versions) > 1) {
            uasort($versions, fn ($a, $b) => $b['D'] <=> $a['D']);
            $active = array_key_first($versions);
            foreach ($versions as $version => $v) {
                if ($version !== $active && (float) $versions[$active]['unchanged_rate'] - (float) $v['unchanged_rate'] > (float) AiDraftSettings::get('quality.canary_gap')) {
                    $alerts[] = ['key' => 'canary_low', 'params' => ['version' => (string) $version, 'rate' => $v['unchanged_rate'], 'active' => $versions[$active]['unchanged_rate']]];
                }
            }
        }

        // Latency over the last day.
        $day = QualityMeasures::measure(QualityMeasures::rows($now->subDay()->startOfDay(), $now->subDay()->startOfDay(), $filters), $now, false);
        if ($day['latency_n'] >= $min && $day['latency_p90'] !== null && $day['latency_p90'] > $target) {
            $alerts[] = ['key' => 'latency_high', 'params' => ['ms' => (string) $day['latency_p90'], 'target' => (string) $target]];
        }

        return array_map(fn ($a) => $a + ['mode' => $photo ? 'photo' : null], $alerts);
    }

    /** @return array{cleared: int, expired: int, notes_cleared: int, photos: int} */
    public static function retention(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return self::logged('ai.draft_retention', function () use ($now) {
            $cut = \App\Support\Privacy\Retention::before('ai_inputs', $now->subDays((int) AiDraftSettings::get('log_days')), $now);
            $counts = ['cleared' => 0, 'expired' => 0, 'notes_cleared' => 0];

            \App\Support\Privacy\Retention::free(AiDraft::everywhere(), 'ai_inputs', 'business_id', ['user_id'])->where('created_at', '<', $cut)->whereNull('text_cleared_at')
                ->where('status', '!=', AiDraft::DRAFTED)->orderBy('created_at')->limit(10000)->get()
                ->each(function (AiDraft $d) use (&$counts) {
                    Reviews::clearText($d);
                    $counts['cleared']++;
                });

            $counts['expired'] = AiReviewItem::query()->where('status', AiReviewItem::PENDING)
                ->whereIn('ai_draft_id', AiDraft::everywhere()->whereNotNull('text_cleared_at')->select('id'))
                ->update(['status' => AiReviewItem::EXPIRED, 'updated_at' => now()]);

            $counts['notes_cleared'] = \App\Support\Privacy\Retention::free(AiReviewItem::query(), 'ai_inputs', 'business_id')->where('week_start', '<', $cut->toDateString())
                ->where(fn ($q) => $q->whereNotNull('note')->orWhereNotNull('eval_suggestion'))
                ->update(['note' => null, 'eval_suggestion' => null, 'updated_at' => now()]);

            $counts['photos'] = DraftPhotos::purge();

            return $counts;
        });
    }

    private static function logged(string $name, callable $work): array
    {
        $run = JobRun::query()->create(['job' => $name, 'run_for' => CarbonImmutable::now('Asia/Dhaka')->toDateString(), 'started_at' => now()]);

        try {
            $counts = $work();
            $run->forceFill(['status' => JobRun::DONE, 'counts' => $counts, 'finished_at' => now()])->save();

            return $counts;
        } catch (Throwable $e) {
            $run->forceFill(['status' => JobRun::FAILED, 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now()])->save();
            Log::error($name.' failed', ['error' => $e->getMessage()]);

            throw $e;
        }
    }
}
