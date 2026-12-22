<?php

namespace App\Modules\AdReview\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdReview\Models\AdRejectReason;
use App\Modules\AdReview\Models\AdReport;
use App\Modules\AdReview\Requests\AdPersonRequest;
use App\Modules\AdReview\Requests\AdTakeDownRequest;
use App\Modules\AdReview\Support\AdReports;
use App\Modules\AdReview\Support\AdReviewException;
use App\Modules\AdReview\Support\AdSanctions;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Support\Access\Access;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** M80.08 What people reported (/admin/ad_reports), one row for each ad, and the decision: nothing wrong, take it down, or that and the person as well. Added by hand (batch 20). */
class AdReportDeskController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->query('status') === AdReport::CLOSED ? AdReport::CLOSED : AdReport::OPEN;
        $rows = AdReport::query()->where('state', $tab)->groupBy('ad_number')
            ->selectRaw("ad_number, (array_agg(ad_id))[1] as ad_id, (array_agg(poster_id))[1] as poster_id, count(*) as people, min(created_at) as first_at, max(closed_at) as last_at, string_agg(distinct reason, ',') as reasons, string_agg(distinct result, ',') as results")
            // Hidden ones are nobody's to see until we decide; then who waits longest.
            ->when($tab === AdReport::OPEN, fn ($q) => $q->orderByRaw('exists (select 1 from ads where ads.id = (array_agg(ad_reports.ad_id))[1] and ads.held_at is not null) desc')->orderByRaw('min(created_at)'), fn ($q) => $q->orderByRaw('max(closed_at) desc'))
            ->orderBy('ad_number')->toBase()->paginate((int) AdSettings::get('per_page'))->withQueryString();

        return view('ad_review::admin.reports', [
            'rows' => $rows, 'tab' => $tab, 'ads' => Ad::query()->sent()->whereIn('id', collect($rows->items())->pluck('ad_id')->filter())->with('user')->get()->keyBy('number'),
            'counts' => collect([AdReport::OPEN, AdReport::CLOSED])->mapWithKeys(fn (string $s) => [$s => AdReport::query()->where('state', $s)->distinct()->count('ad_number')])->all(),
            'late' => fn (string $first) => AdReports::isLate(Carbon::parse($first)),
        ]);
    }

    public function show(Request $request, string $number): View
    {
        $reports = AdReport::query()->where('ad_number', $number)->with(['user', 'closer', 'poster'])->orderBy('created_at')->orderBy('id')->get();
        abort_if($reports->isEmpty(), 404);
        // One that was taken back to be changed is a draft: not shown, but its reports can be settled.
        $ad = Ad::query()->sent()->where('number', $number)->with(['category.parent', 'user', 'photos'])->first();
        $posterId = (string) $reports->last()->poster_id;
        $step = $posterId === '' ? 1 : AdSanctions::nextStep($posterId);

        return view('ad_review::admin.report', [
            'number' => $number, 'ad' => $ad, 'reports' => $reports, 'poster' => $reports->last()->poster, 'records' => AdReports::records($reports->pluck('user_id')->map(strval(...))->all()),
            'open' => $reports->contains('state', AdReport::OPEN), 'draft' => $ad === null && Ad::query()->where('number', $number)->exists(),
            'ladder' => AdRejectReason::query()->active()->where('starts_ladder', true)->get(), 'step' => $step, 'mayStep' => ! AdSanctions::isHard($step) || Access::allows('admin.ad.sanction'),
            'own' => $posterId === (string) $request->user('admin')->getKey(),
        ]);
    }

    public function fine(Request $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, fn (string $admin) => AdReports::fine($number, $admin), 'fine');
    }

    public function down(AdTakeDownRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, fn (string $admin) => AdReports::down($number, $request->key(), $request->words(), $admin, $request->ladder()), 'report_down');
    }

    public function person(AdPersonRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, fn (string $admin) => AdReports::down($number, null, (string) $request->validated('why'), $admin, person: ['kind' => (string) $request->validated('kind'), 'until' => $request->until()]), 'report_person');
    }

    /** @param Closure(string): void $do */
    private function act(Request $request, string $number, Closure $do, string $done): RedirectResponse
    {
        try {
            $do((string) $request->user('admin')->getKey());
        } catch (AdReviewException $e) {
            $to = redirect()->route('admin.ad_reports.show', $number);

            return $e->field === 'ad' ? $to->with('error', $e->userMessage()) : $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('admin.ad_reports.index')->with('success', __('ad_review.done.'.$done, ['number' => $number]));
    }
}
