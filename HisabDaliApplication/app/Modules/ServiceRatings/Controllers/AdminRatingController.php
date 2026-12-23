<?php

namespace App\Modules\ServiceRatings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ServiceRatings\Models\ServiceMark;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Models\StandingStep;
use App\Modules\ServiceRatings\Requests\RatingNoteRequest;
use App\Modules\ServiceRatings\Support\RatingDesk;
use App\Modules\ServiceRatings\Support\RatingException;
use App\Modules\ServiceRatings\Support\RatingRules;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M81.12 /admin/service_ratings: ratings providers asked to look at,
 * objections to marks, providers in training or stopped, hidden ones, all;
 * one rating with keep, hide with a reason, show again. Added by hand
 * (batch 24).
 */
class AdminRatingController extends Controller
{
    /** Ratings, then marks (objections), then providers (standing). */
    public const TABS = ['asked', 'objections', 'standing', 'hidden', 'all'];

    public function index(Request $request): View
    {
        $search = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $counts = collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($t, '')->count()])->all();
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status')
            : ($search !== '' ? 'all' : (collect(['asked', 'objections', 'standing'])->first(fn (string $t) => $counts[$t] > 0) ?? 'all'));
        $rows = $this->of($tab, $search);

        match ($tab) {
            'objections' => $rows->with(['booking', 'provider'])->orderBy('objected_at')->orderBy('id'),
            'standing' => $rows->with('provider')->orderBy('begun_at')->orderBy('id'),
            'asked' => $rows->with(['booking', 'provider'])->orderBy('reported_at')->orderBy('id'),
            default => $rows->with(['booking', 'provider'])->orderByDesc('written_at')->orderByDesc('id'),
        };

        return view('service_ratings::admin.index', ['rows' => $rows->paginate((int) RatingRules::get('per_page'))->withQueryString(), 'tab' => $tab, 'counts' => $counts, 'search' => $search]);
    }

    public function show(string $rating): View
    {
        $row = ServiceRating::query()->with(['booking', 'provider'])->findOrFail($rating);

        return view('service_ratings::admin.show', ['rating' => $row, 'other' => ServiceRating::query()->where('service_booking_id', $row->service_booking_id)->whereKeyNot($row->getKey())->first()]);
    }

    public function keep(RatingNoteRequest $request, string $rating): RedirectResponse
    {
        return $this->act($request, $rating, 'kept', fn (ServiceRating $row, string $note, User $admin) => RatingDesk::keep($row, $note, $admin));
    }

    public function hide(RatingNoteRequest $request, string $rating): RedirectResponse
    {
        return $this->act($request, $rating, 'hidden', fn (ServiceRating $row, string $note, User $admin) => RatingDesk::hide($row, (string) $request->validated('reason'), $note, $admin));
    }

    public function showAgain(RatingNoteRequest $request, string $rating): RedirectResponse
    {
        return $this->act($request, $rating, 'shown_again', fn (ServiceRating $row, string $note, User $admin) => RatingDesk::showAgain($row, $note, $admin));
    }

    private function of(string $tab, string $search): Builder
    {
        $provider = fn (Builder $q) => $search === '' ? $q : $q->whereHas('provider', fn (Builder $p) => $p->search($search));

        return match ($tab) {
            'objections' => $provider(ServiceMark::query()->asked()),
            // Only what waits for somebody here: a pause ends by itself.
            'standing' => $provider(StandingStep::query()->running()),
            'asked' => ServiceRating::query()->where('report_state', ServiceRating::ASKED)->search($search),
            'hidden' => ServiceRating::query()->whereNotNull('hidden_at')->search($search),
            default => ServiceRating::query()->search($search),
        };
    }

    private function act(RatingNoteRequest $request, string $id, string $done, Closure $step): RedirectResponse
    {
        $row = ServiceRating::query()->findOrFail($id);
        $to = redirect()->route('admin.service_ratings.show', $row->getKey());

        try {
            $step($row, (string) $request->validated('note'), $request->user('admin'));
        } catch (RatingException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        }

        return $to->with('success', __('service_rating.done.'.$done));
    }
}
