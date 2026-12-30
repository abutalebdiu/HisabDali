<?php

namespace App\Modules\AiDrafts\Support;

use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiReviewItem;
use App\Modules\Home\Support\Home;
use App\Modules\Operations\Models\JobRun;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * M36.08 BR-M36.08-04 the weekly review sample. Added by hand. Every
 * Monday 04:00 Asia/Dhaka (routes/console.php, batch report) it takes up
 * to ai_drafts.review.weekly_sample_size drafts created Monday to Sunday of
 * the previous week: discarded_share % from X_w (discarded as wrong),
 * edited_share % from E (changed), the rest at random from U (confirmed);
 * a shortfall passes on in the order X_w → E → U → F (failed drafts that
 * have text: invalid_output, not_understood, unsupported). Within a stratum
 * the pick is random with a seed kept in job_runs and on the items.
 * A draft whose text was cleared, or that was sampled before, is never
 * taken (FR-M36.08-06). STAND-IN for NTF-37 "items ready": an audit event
 * and a log line (batch report).
 */
final class ReviewSampler
{
    public const NAME = 'ai.review_sample';

    public const FAILED_WITH_TEXT = ['invalid_output', 'not_understood', 'unsupported'];

    /** @return array{week_start: string, seed: string, taken: array<string, int>} */
    public static function run(?CarbonImmutable $today = null, ?string $seed = null): array
    {
        $today ??= CarbonImmutable::now('Asia/Dhaka');
        $weekStart = $today->startOfWeek(CarbonImmutable::MONDAY)->subWeek()->startOfDay();
        $seed ??= Str::random(16);
        $run = JobRun::query()->create(['job' => self::NAME, 'run_for' => $weekStart->toDateString(), 'started_at' => now()]);

        try {
            $result = DB::transaction(fn () => self::sample($weekStart, $seed));
            $run->forceFill(['status' => JobRun::DONE, 'counts' => $result, 'finished_at' => now()])->save();
        } catch (\Throwable $e) {
            $run->forceFill(['status' => JobRun::FAILED, 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now()])->save();
            Log::error('ai.review_sample failed', ['error' => $e->getMessage()]);

            throw $e;
        }

        if (array_sum($result['taken']) > 0) {
            Audit::record('ai.assistant.review.sampled', null, summary: __('ai_review.messages.sampled', ['n' => array_sum($result['taken'])], 'bn'),
                meta: $result, business: false, actorType: 'system');
            Log::info('ai.review_sample: items ready for review', $result);
        }

        return $result;
    }

    /** @return array{week_start: string, seed: string, taken: array<string, int>} */
    public static function sample(CarbonImmutable $weekStart, string $seed): array
    {
        $size = max(0, (int) AiDraftSettings::get('review.weekly_sample_size'));
        $targets = [
            'discarded' => (int) round($size * (float) AiDraftSettings::get('review.discarded_share') / 100),
            'edited' => (int) round($size * (float) AiDraftSettings::get('review.edited_share') / 100),
        ];
        $targets['unchanged'] = max(0, $size - $targets['discarded'] - $targets['edited']);
        $targets['failed'] = 0;

        $taken = ['discarded' => 0, 'edited' => 0, 'unchanged' => 0, 'failed' => 0];
        $carry = 0;
        $n = 0;

        foreach (['discarded', 'edited', 'unchanged', 'failed'] as $stratum) {
            $want = $targets[$stratum] + $carry;
            $pool = self::pool($stratum, $weekStart);
            $pool = self::shuffle($pool, $seed.'|'.$stratum);
            $pick = array_slice($pool, 0, $want);

            foreach ($pick as $draft) {
                AiReviewItem::query()->create([
                    'ai_draft_id' => $draft['id'], 'business_id' => $draft['business_id'], 'week_start' => $weekStart->toDateString(),
                    'stratum' => $stratum, 'status' => AiReviewItem::PENDING, 'seed' => $seed,
                ]);
                $n++;
            }

            $taken[$stratum] = count($pick);
            $carry = $want - count($pick);
        }

        return ['week_start' => $weekStart->toDateString(), 'seed' => $seed, 'taken' => $taken];
    }

    /** @return list<array{id: string, business_id: string}> */
    private static function pool(string $stratum, CarbonImmutable $weekStart): array
    {
        $q = AiDraft::everywhere()
            ->where('created_at', '>=', $weekStart->utc())
            ->where('created_at', '<', $weekStart->addWeek()->utc())
            ->whereNull('text_cleared_at')->whereNotNull('input_text_masked')
            ->whereNotExists(fn ($s) => $s->from('ai_review_items')->whereColumn('ai_review_items.ai_draft_id', 'ai_drafts.id'))
            // Batch 32: what somebody wrote in the book of a person or a family is read by nobody here while its switch for AI is off (HomeAi).
            ->whereNotExists(fn ($s) => $s->from('businesses')->whereColumn('businesses.id', 'ai_drafts.business_id')
                ->whereIn('businesses.type', Home::privateTypes())->whereRaw("COALESCE(businesses.settings->'home_ai'->>'on', 'false') <> 'true'"));

        match ($stratum) {
            'discarded' => $q->where('status', AiDraft::DISCARDED)
                ->where(fn ($w) => $w->whereNull('discard_reason')
                    ->orWhereIn('discard_reason', array_values(array_diff(AiDraftSettings::list('user_reasons'), ['changed_mind'])))
                    ->orWhere('discard_reason', 'superseded')),
            'edited' => $q->where('status', AiDraft::CHANGED),
            'unchanged' => $q->where('status', AiDraft::CONFIRMED),
            default => $q->where('status', AiDraft::FAILED)->whereIn('error_code', self::FAILED_WITH_TEXT),
        };

        return $q->orderBy('id')->get(['id', 'business_id'])
            ->map(fn ($d) => ['id' => (string) $d->id, 'business_id' => (string) $d->business_id])->all();
    }

    /** A shuffle that gives the same order for the same seed. */
    private static function shuffle(array $items, string $seed): array
    {
        $keyed = [];
        foreach ($items as $item) {
            $keyed[hash('sha256', $seed.'|'.$item['id'])] = $item;
        }
        ksort($keyed);

        return array_values($keyed);
    }
}
