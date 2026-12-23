<?php

namespace App\Modules\AdRatings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Requests\AdRatingNoteRequest;
use App\Modules\AdRatings\Support\AdRatingException;
use App\Modules\AdRatings\Support\AdRatings;
use App\Modules\AdRatings\Support\AdRatingSums;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M80.15 HisabDali's side of opinions about posters (/admin/ad_ratings): what posters asked to look at, one opinion with its earlier texts, keep, hide with a reason, show again. Added by hand (batch 24). */
class AdminAdRatingController extends Controller
{
    public const TABS = ['asked', 'hidden', 'all'];

    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($search === '' ? 'asked' : 'all');

        return view('ad_ratings::admin.index', [
            'ratings' => $this->of($tab)->search($search)->with(['ad', 'poster:id,name'])->orderBy($tab === 'asked' ? 'reported_at' : 'written_at', $tab === 'asked' ? 'asc' : 'desc')->orderBy('id')
                ->paginate(AdRatings::PER_PAGE)->withQueryString(),
            'tab' => $tab, 'search' => $search, 'counts' => collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t)->count()])->all(),
        ]);
    }

    public function show(string $rating): View
    {
        $row = AdRating::query()->with(['versions', 'ad', 'poster:id,name'])->findOrFail($rating);

        return view('ad_ratings::admin.show', ['rating' => $row, 'sum' => AdRatingSums::of((string) $row->poster_id)]);
    }

    public function keep(AdRatingNoteRequest $request, string $rating): RedirectResponse
    {
        return $this->act($request, $rating, 'kept', fn (AdRating $row, string $note, string $adminId) => AdRatings::keep($row, $note, $adminId));
    }

    public function hide(AdRatingNoteRequest $request, string $rating): RedirectResponse
    {
        return $this->act($request, $rating, 'hidden', fn (AdRating $row, string $note, string $adminId) => AdRatings::hide($row, (string) $request->validated('reason'), $note, $adminId));
    }

    public function showAgain(AdRatingNoteRequest $request, string $rating): RedirectResponse
    {
        return $this->act($request, $rating, 'shown_again', fn (AdRating $row, string $note, string $adminId) => AdRatings::showAgain($row, $note, $adminId));
    }

    private function of(string $tab): Builder
    {
        return match ($tab) {
            'asked' => AdRating::query()->where('report_state', AdRating::ASKED),
            'hidden' => AdRating::query()->whereNotNull('hidden_at'),
            default => AdRating::query(),
        };
    }

    private function act(AdRatingNoteRequest $request, string $id, string $done, Closure $step): RedirectResponse
    {
        $row = AdRating::query()->findOrFail($id);
        $to = redirect()->route('admin.ad_ratings.show', $row->getKey());

        try {
            $step($row, (string) $request->validated('note'), (string) $request->user('admin')->getKey());
        } catch (AdRatingException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        }

        return $to->with('success', __('ad_rating.done.'.$done));
    }
}
