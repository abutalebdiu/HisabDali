<?php

namespace App\Modules\ServiceRatings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceRatings\Models\ServiceMark;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Models\StandingStep;
use App\Modules\ServiceRatings\Requests\RatingNoteRequest;
use App\Modules\ServiceRatings\Requests\StandingStepRequest;
use App\Modules\ServiceRatings\Support\Marks;
use App\Modules\ServiceRatings\Support\RatingException;
use App\Modules\ServiceRatings\Support\Ratings;
use App\Modules\ServiceRatings\Support\Standing;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M81.12 How one provider stands (/admin/service_ratings/providers/{id}): stars, marks, steps; training and pauses, ending them, taking a mark away. Added by hand (batch 24). */
class AdminStandingController extends Controller
{
    public function show(string $provider): View
    {
        $row = Provider::query()->findOrFail($provider);
        $id = (string) $row->getKey();

        return view('service_ratings::admin.provider', [
            'provider' => $row, 'figure' => Ratings::of($row), 'recent' => Standing::recent($id), 'least' => Standing::least(), 'next' => Standing::next($row), 'spread' => Ratings::spread($id),
            'steps' => StandingStep::query()->where('service_provider_id', $id)->with(['mark.booking', 'ender'])->orderByDesc('begun_at')->orderByDesc('id')->limit(50)->get(),
            'marks' => ServiceMark::query()->where('service_provider_id', $id)->where('side', ServiceMark::PROVIDER)->with('booking')->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get(),
            'low' => ServiceRating::query()->where('side', ServiceRating::BUYER)->counted()->where('service_provider_id', $id)->where('stars', '<=', 3)->with('booking')->orderByDesc('opened_at')->limit(10)->get(),
        ]);
    }

    public function put(StandingStepRequest $request, string $provider): RedirectResponse
    {
        $row = Provider::query()->findOrFail($provider);
        $data = $request->validated();

        return $this->act($request, redirect()->route('admin.service_ratings.provider', $row->getKey()), 'step', fn (User $admin) => Standing::put($row, (string) $data['kind'], isset($data['days']) ? (int) $data['days'] : null, (string) $data['note'], $admin));
    }

    public function end(RatingNoteRequest $request, string $step): RedirectResponse
    {
        $row = StandingStep::query()->findOrFail($step);

        return $this->act($request, redirect()->route('admin.service_ratings.provider', $row->service_provider_id), 'step_end', fn (User $admin) => Standing::end($row, (string) $request->validated('note'), $admin));
    }

    public function takeAway(RatingNoteRequest $request, string $mark): RedirectResponse
    {
        return $this->mark($request, $mark, 'mark_taken', fn (ServiceMark $row, User $admin) => Marks::takeAway($row, (string) $request->validated('note'), $admin));
    }

    public function keepMark(RatingNoteRequest $request, string $mark): RedirectResponse
    {
        return $this->mark($request, $mark, 'mark_kept', fn (ServiceMark $row, User $admin) => Marks::keep($row, (string) $request->validated('note'), $admin));
    }

    /** @param Closure(ServiceMark, User): mixed $step */
    private function mark(Request $request, string $id, string $done, Closure $step): RedirectResponse
    {
        $row = ServiceMark::query()->findOrFail($id);
        $to = $row->side === ServiceMark::PROVIDER && $row->service_provider_id !== null ? redirect()->to(route('admin.service_ratings.provider', $row->service_provider_id).'#marks') : redirect()->route('admin.service_ratings.index', ['status' => 'objections']);

        return $this->act($request, $to, $done, fn (User $admin) => $step($row, $admin));
    }

    /** @param Closure(User): mixed $step */
    private function act(Request $request, RedirectResponse $to, string $done, Closure $step): RedirectResponse
    {
        try {
            $step($request->user('admin'));
        } catch (RatingException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        }

        return $to->with('success', __('service_rating.done.'.$done));
    }
}
