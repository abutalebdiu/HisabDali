<?php

namespace App\Modules\ServiceRatings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Providers;
use App\Modules\ServiceRatings\Models\ServiceMark;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Models\StandingStep;
use App\Modules\ServiceRatings\Requests\ObjectionRequest;
use App\Modules\ServiceRatings\Requests\RateRequest;
use App\Modules\ServiceRatings\Requests\RatingAnswerRequest;
use App\Modules\ServiceRatings\Requests\RatingNoteRequest;
use App\Modules\ServiceRatings\Support\Marks;
use App\Modules\ServiceRatings\Support\RatingDesk;
use App\Modules\ServiceRatings\Support\RatingException;
use App\Modules\ServiceRatings\Support\RatingRules;
use App\Modules\ServiceRatings\Support\Ratings;
use App\Modules\ServiceRatings\Support\Standing;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M81.12 /panel/service_ratings: the stars of the open business, how it stands with not coming and calling off, answering, asking HisabDali to look, and rating a buyer. Added by hand (batch 24). */
class ProviderRatingController extends Controller
{
    public const TABS = ['to_answer', 'all', 'reported'];

    public function index(Request $request): View
    {
        $provider = Providers::of(CurrentBusiness::get());

        if ($provider === null) {
            return view('service_ratings::panel.index', ['provider' => null]);
        }

        $id = (string) $provider->getKey();
        $counts = collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->of($id, $t)->count()])->all();
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : ($counts['to_answer'] > 0 ? 'to_answer' : 'all');
        $services = Ratings::byService($id);

        return view('service_ratings::panel.index', [
            'provider' => $provider, 'figure' => Ratings::of($provider), 'spread' => Ratings::spread($id),
            'services' => $services, 'items' => ServiceItem::query()->whereKey(array_keys($services))->orderBy('position')->get(),
            'running' => Standing::running($id), 'next' => Standing::next($provider), 'least' => Standing::least(), 'recent' => Standing::recent($id),
            'steps' => StandingStep::query()->where('service_provider_id', $id)->orderByDesc('begun_at')->orderByDesc('id')->limit(5)->get(),
            'marks' => ServiceMark::query()->where('service_provider_id', $id)->where('side', ServiceMark::PROVIDER)->with('booking')->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get(),
            'toRate' => ServiceBooking::query()->where('business_id', $provider->business_id)->where('service_provider_id', $id)->whereNull('parent_id')->where('state', ServiceBooking::DONE)->whereNotNull('user_id')->where('done_at', '>', now()->subDays((int) ServiceSettings::get('rating_days')))
                ->whereNotIn('id', ServiceRating::query()->where('service_provider_id', $id)->where('side', ServiceRating::PROVIDER)->select('service_booking_id'))->orderByDesc('done_at')->limit(10)->get()
                ->filter(fn (ServiceBooking $b) => Ratings::whyNot($b, ServiceRating::PROVIDER) === null)->values(),
            'ratings' => $this->of($id, $tab)->with('booking')->orderByDesc('opened_at')->orderByDesc('id')->paginate((int) RatingRules::get('per_page'))->withQueryString(), 'tab' => $tab, 'counts' => $counts,
        ]);
    }

    /** The provider rates the buyer of a job, or changes it while nobody has read it. */
    public function rate(RateRequest $request, string $number): RedirectResponse
    {
        $id = Bookings::asked((string) CurrentBusiness::get()->getKey(), $number);
        // Only the one that did the work.
        $booking = ServiceBooking::query()->where('business_id', CurrentBusiness::get()->getKey())->findOrFail($id);

        return $this->act(redirect()->to(route('panel.service_bookings.show', $number).'#rate'), 'rated', fn (User $by) => Ratings::write($booking, ServiceRating::PROVIDER, (int) $request->validated('stars'), $request->words(), null, $by));
    }

    public function answer(RatingAnswerRequest $request, string $rating): RedirectResponse
    {
        return $this->act(back(), 'answered', fn (User $by) => RatingDesk::answer($this->rating($rating), (string) $request->validated('answer'), $by));
    }

    public function report(RatingNoteRequest $request, string $rating): RedirectResponse
    {
        return $this->act(back(), 'reported', fn (User $by) => RatingDesk::report($this->rating($rating), (string) $request->validated('reason'), (string) $request->validated('note'), $by));
    }

    public function object(ObjectionRequest $request, string $mark): RedirectResponse
    {
        $row = ServiceMark::query()->where('business_id', CurrentBusiness::get()->getKey())->where('side', ServiceMark::PROVIDER)->findOrFail($mark);

        return $this->act(redirect()->to(route('panel.service_ratings.index').'#marks'), 'objected', fn (User $by) => Marks::object($row, (string) $request->validated('objection'), $by));
    }

    private function rating(string $id): ServiceRating
    {
        return ServiceRating::query()->shown()->where('business_id', CurrentBusiness::get()->getKey())->findOrFail($id);
    }

    private function of(string $providerId, string $tab): Builder
    {
        $rows = ServiceRating::query()->shown()->where('service_provider_id', $providerId);

        return match ($tab) {
            'to_answer' => $rows->whereNull('answer')->whereNull('hidden_at'),
            'reported' => $rows->whereNotNull('report_state'),
            default => $rows,
        };
    }

    private function act(RedirectResponse $to, string $done, Closure $step): RedirectResponse
    {
        try {
            $step(request()->user());
        } catch (RatingException $e) {
            $to->withInput()->withErrors([$e->field => $e->userMessage()]);

            // The page of a booking lists its errors itself; here the form may be gone already.
            return $done === 'rated' ? $to : $to->with('error', $e->userMessage());
        }

        return $to->with('success', __('service_rating.done.'.$done));
    }
}
