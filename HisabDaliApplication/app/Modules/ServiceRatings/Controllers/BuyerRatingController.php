<?php

namespace App\Modules\ServiceRatings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceRatings\Models\ServiceMark;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Requests\ObjectionRequest;
use App\Modules\ServiceRatings\Requests\RateRequest;
use App\Modules\ServiceRatings\Support\Marks;
use App\Modules\ServiceRatings\Support\RatingException;
use App\Modules\ServiceRatings\Support\RatingRules;
use App\Modules\ServiceRatings\Support\Ratings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M81.12 The buyer: a rating for a job of their own, "I did not ask to call it off", and /account/service_ratings with what they wrote, what providers think of them and what counts against them. Added by hand (batch 24). */
class BuyerRatingController extends Controller
{
    public function index(Request $request): Response
    {
        $id = (string) $request->user()->getKey();

        return response()->view('service_ratings::site.index', [
            'figure' => Ratings::ofBuyer($id), 'often' => Marks::ofBuyer($id),
            'waiting' => ServiceBooking::query()->where('user_id', $id)->whereNull('parent_id')->where('state', ServiceBooking::DONE)->where('done_at', '>', now()->subDays((int) ServiceSettings::get('rating_days')))
                ->whereNotIn('id', ServiceRating::query()->where('user_id', $id)->where('side', ServiceRating::BUYER)->select('service_booking_id'))->orderByDesc('done_at')->limit(10)->get()
                ->filter(fn (ServiceBooking $b) => Ratings::whyNot($b, ServiceRating::BUYER) === null)->values(),
            'written' => ServiceRating::query()->where('user_id', $id)->where('side', ServiceRating::BUYER)->with('booking')->orderByDesc('written_at')->orderByDesc('id')->paginate((int) RatingRules::get('per_page')),
            'aboutMe' => ServiceRating::query()->where('user_id', $id)->where('side', ServiceRating::PROVIDER)->whereNotNull('opened_at')->with('booking')->orderByDesc('opened_at')->limit(20)->get(),
            'marks' => ServiceMark::query()->where('user_id', $id)->where('side', ServiceMark::BUYER)->with('booking')->orderByDesc('created_at')->limit(20)->get(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function rate(RateRequest $request, string $number): RedirectResponse
    {
        $booking = ServiceBooking::query()->findOrFail(Bookings::own($request->user(), $number));

        return $this->act(redirect()->to(route('services.booking', $number).'#rate'), 'rated', fn (User $by) => Ratings::write($booking, ServiceRating::BUYER, (int) $request->validated('stars'), $request->words(), $request->validated('body'), $by));
    }

    public function deny(Request $request, string $number): RedirectResponse
    {
        $booking = ServiceBooking::query()->findOrFail(Bookings::own($request->user(), $number));

        return $this->act(redirect()->route('services.booking', $number), 'denied', fn (User $by) => Marks::deny($booking, $by));
    }

    public function object(ObjectionRequest $request, string $mark): RedirectResponse
    {
        $row = ServiceMark::query()->where('user_id', $request->user()->getKey())->where('side', ServiceMark::BUYER)->findOrFail($mark);

        return $this->act(redirect()->to(route('account.service_ratings').'#marks'), 'objected', fn (User $by) => Marks::object($row, (string) $request->validated('objection'), $by));
    }

    private function act(RedirectResponse $to, string $done, Closure $step): RedirectResponse
    {
        try {
            $step(request()->user());
        } catch (RatingException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('status', __('service_rating.done.'.$done));
    }
}
