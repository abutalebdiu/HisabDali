<?php

namespace App\Modules\AiDrafts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\PlatformAdmin;
use App\Modules\AiDrafts\Models\AiReviewItem;
use App\Modules\AiDrafts\Requests\AiReviewItemRequest;
use App\Modules\AiDrafts\Requests\AiReviewSkipRequest;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Modules\AiDrafts\Support\DraftException;
use App\Modules\AiDrafts\Support\ReviewSampler;
use App\Modules\AiDrafts\Support\Reviews;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M36.08 the review queue of sampled AI drafts (platform admin). Generated
 * by "php artisan hisab:crud ai_review_items", then hand-edited: no create,
 * edit or delete — items come from the weekly sampler; a reviewer gives a
 * verdict (update) or skips with a reason; "এখনই নমুনা নিন" runs the sampler
 * for last week; the suggested evaluation cases are exported as CSV for the
 * developers to rewrite (BR-M36.08-07: never copied into the set as they are).
 */
class AiReviewItemController extends Controller
{
    public function index(Request $request): View
    {
        $search = (string) $request->query('q', '');
        $status = in_array($request->query('status'), AiReviewItem::STATUSES, true) ? (string) $request->query('status') : AiReviewItem::PENDING;
        $stratum = in_array($request->query('stratum'), AiReviewItem::STRATA, true) ? (string) $request->query('stratum') : null;
        $verdict = in_array($request->query('verdict'), AiReviewItem::VERDICTS, true) ? (string) $request->query('verdict') : null;

        $items = AiReviewItem::query()->with('draft:id,draft_kind,status,input_mode,created_at,discard_reason')
            ->where('status', $status)
            ->when($stratum, fn ($q) => $q->where('stratum', $stratum))
            ->when($verdict, fn ($q) => $q->where('verdict', $verdict))
            ->search($search)
            ->orderByDesc('week_start')->orderBy('stratum')->orderBy('id')
            ->paginate((int) AiDraftSettings::get('review.per_page'))->withQueryString();

        return view('ai_drafts::ai_review.index', compact('items', 'search', 'status', 'stratum', 'verdict'));
    }

    public function show(AiReviewItem $aiReviewItem): View
    {
        return view('ai_drafts::ai_review.show', [
            'item' => $aiReviewItem,
            'view' => Reviews::view($aiReviewItem),
            'fieldChoices' => Reviews::FIELDS,
        ]);
    }

    public function update(AiReviewItemRequest $request, AiReviewItem $aiReviewItem): RedirectResponse
    {
        /** @var PlatformAdmin $admin */
        $admin = PlatformAdmin::query()->where('user_id', $request->user('admin')->getKey())->firstOrFail();
        $data = $request->validated();

        try {
            Reviews::save($aiReviewItem, $admin, $data, (int) $data['version']);
        } catch (DraftException $e) {
            return back()->withInput()->with('error', __('ai_review.messages.'.$e->key));
        }

        return redirect()->route('admin.ai_review.index')
            ->with('success', __('ai_review.messages.saved').($data['verdict'] === 'masking_gap' ? ' '.__('ai_review.messages.masking_gap_cleared') : ''));
    }

    public function skip(AiReviewSkipRequest $request, AiReviewItem $aiReviewItem): RedirectResponse
    {
        $data = $request->validated();

        try {
            Reviews::skip($aiReviewItem, (string) $data['reason'], (int) $data['version']);
        } catch (DraftException $e) {
            return back()->withInput()->with('error', __('ai_review.messages.'.$e->key));
        }

        return redirect()->route('admin.ai_review.index')->with('success', __('ai_review.messages.skipped'));
    }

    /** Run the weekly sampler now for last week (it never takes a draft twice). */
    public function sample(): RedirectResponse
    {
        $result = ReviewSampler::run();

        return redirect()->route('admin.ai_review.index')
            ->with('success', __('ai_review.messages.sampled', ['n' => array_sum($result['taken'])]));
    }

    /** Suggested evaluation cases (masked), for developers to rewrite as synthetic cases. */
    public function suggestions(): StreamedResponse
    {
        $items = AiReviewItem::query()->whereNotNull('eval_suggestion')->with('draft:id,draft_kind')
            ->orderByDesc('reviewed_at')->limit(1000)->get();

        Audit::record('ai.assistant.review.exported', null, summary: (string) $items->count(), business: false);

        return response()->streamDownload(function () use ($items) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, [__('ai_review.fields.week_start'), __('ai_review.fields.kind'), __('ai_review.fields.verdict'), __('ai_review.fields.error_fields'), __('ai_review.fields.eval_suggestion')]);
            foreach ($items as $item) {
                \App\Support\Csv::put($out, [$item->week_start?->toDateString(), $item->draft?->draft_kind ? __('ai_drafts.kinds.'.$item->draft->draft_kind) : '—',
                    $item->verdict ? __('ai_review.verdicts.'.$item->verdict) : '—', implode(', ', (array) $item->error_fields), $item->eval_suggestion]);
            }
            fclose($out);
        }, 'ai-eval-suggestions.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
