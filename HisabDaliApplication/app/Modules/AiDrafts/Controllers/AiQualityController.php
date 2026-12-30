<?php

namespace App\Modules\AiDrafts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiReviewItem;
use App\Modules\AiDrafts\Requests\AiQualityRequest;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Modules\AiDrafts\Support\DraftJobs;
use App\Modules\AiDrafts\Support\DraftKinds;
use App\Modules\AiDrafts\Support\QualityMeasures;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M36.08 "মান" — AI draft quality on PG-D18 (platform admin). Added by
 * hand: the measures of BR-M36.08-01 for a period (default the last
 * quality.window_days), per kind, per prompt version and per week, the
 * field error rates, photos apart from words (M36.03), the alert checks of BR-M36.08-03, the review verdict
 * counts, and the "পাইলট মূল্যায়ন" CSV (counts, rates and cost only, no
 * text, user or business: FR-M36.08-11).
 */
class AiQualityController extends Controller
{
    public function index(AiQualityRequest $request): View
    {
        [$from, $to] = $request->period();
        $filters = $request->filters();
        $now = CarbonImmutable::now('Asia/Dhaka');
        $key = 'ai_quality:'.md5(json_encode([$from->toDateString(), $to->toDateString(), $filters]));
        $minutes = (int) AiDraftSettings::get('quality.cache_minutes');

        [$m, $weeks] = Cache::remember($key, now()->addMinutes($minutes), fn () => [
            QualityMeasures::compute($from, $to, $filters, $now),
            QualityMeasures::weekly((int) AiDraftSettings::get('quality.weeks_shown'), $filters, $now),
        ]);

        return view('ai_drafts::ai_quality.index', [
            'm' => $m,
            'weeks' => $weeks,
            'alerts' => DraftJobs::alerts($m, $now, $filters),
            'verdicts' => $this->verdicts($from, $to),
            'pending' => AiReviewItem::query()->where('status', AiReviewItem::PENDING)->count(),
            'from' => $from,
            'to' => $to,
            'filters' => $filters,
            'kinds' => DraftKinds::all(),
            'versions' => AiDraft::everywhere()->whereNotNull('prompt_version')->distinct()->orderBy('prompt_version')->pluck('prompt_version')->all(),
            'minSample' => (int) AiDraftSettings::get('quality.min_sample'),
        ]);
    }

    /** "পাইলট মূল্যায়ন": measures by month, prompt version and kind, the verdict counts and the cost. */
    public function export(AiQualityRequest $request): StreamedResponse
    {
        [$from, $to] = $request->period();
        $filters = $request->filters();
        $now = CarbonImmutable::now('Asia/Dhaka');

        Audit::record('ai.assistant.quality.exported', null, summary: $from->toDateString().' – '.$to->toDateString(),
            meta: ['from' => $from->toDateString(), 'to' => $to->toDateString()] + $filters, business: false);

        return response()->streamDownload(function () use ($from, $to, $filters, $now) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $cols = ['U', 'E', 'X', 'X_w', 'A', 'P', 'F', 'C', 'D', 'unchanged_rate', 'edited_rate', 'discard_rate', 'wrong_rate',
                'abandon_rate', 'question_rate', 'failure_rate', 'cost_paisa', 'cost_per_confirmed_paisa', 'latency_p50', 'latency_p90'];
            \App\Support\Csv::put($out, array_merge([__('ai_quality.csv.month'), __('ai_quality.csv.prompt_version'), __('ai_quality.csv.kind')],
                array_map(fn ($c) => __('ai_quality.measures.'.$c), $cols)));

            $month = $from->startOfMonth();
            while ($month->lessThanOrEqualTo($to)) {
                $mFrom = $month->greaterThan($from) ? $month : $from;
                $mTo = $month->endOfMonth()->startOfDay()->lessThan($to) ? $month->endOfMonth()->startOfDay() : $to;
                $rows = QualityMeasures::rows($mFrom, $mTo, $filters);
                $groups = [];
                foreach ($rows as $r) {
                    $groups[($r['prompt_version'] ?? '—').'|'.($r['draft_kind'] ?? '—')][] = $r;
                }
                ksort($groups);
                foreach ($groups as $g => $part) {
                    [$version, $kind] = explode('|', $g);
                    $m = QualityMeasures::measure($part, $now, false);
                    \App\Support\Csv::put($out, array_merge([$month->format('Y-m'), $version, $kind === '—' ? '—' : __('ai_drafts.kinds.'.$kind)],
                        array_map(fn ($c) => $m[$c] ?? '—', $cols)));
                }
                $month = $month->addMonthNoOverflow();
            }

            \App\Support\Csv::put($out, []);
            \App\Support\Csv::put($out, [__('ai_quality.csv.verdicts'), __('ai_quality.csv.count')]);
            foreach ($this->verdicts($from, $to) as $verdict => $n) {
                \App\Support\Csv::put($out, [__('ai_review.verdicts.'.$verdict), $n]);
            }

            fclose($out);
        }, 'ai-quality-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Verdict counts of items reviewed in the period. @return array<string, int> */
    private function verdicts(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $counts = AiReviewItem::query()->where('status', AiReviewItem::REVIEWED)
            ->where('reviewed_at', '>=', $from->startOfDay()->utc())->where('reviewed_at', '<', $to->addDay()->startOfDay()->utc())
            ->selectRaw('verdict, count(*) as n')->groupBy('verdict')->pluck('n', 'verdict')->all();

        return array_map('intval', array_intersect_key($counts + array_fill_keys(AiReviewItem::VERDICTS, 0), array_flip(AiReviewItem::VERDICTS)));
    }
}
