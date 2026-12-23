<?php

namespace App\Modules\ServiceBookings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Requests\ReasonRequest;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * M81.05 Bookings the open business is or was asked for (/panel/service_bookings).
 * Before it says yes it sees the work, the upazila, the time, the problem and
 * a first name; address and mobile only while it has the confirmed booking.
 * Of one that went elsewhere only the bare facts stay. Added by hand (batch 22).
 */
class ProviderBookingController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();
        $id = (string) $business->getKey();
        Bookings::settleFor($id);
        $asks = fn () => BookingAsk::query()->where('business_id', $id)->with('booking');
        $ahead = fn ($q) => $q->where('starts_at', '>', now());

        return view('service_bookings::panel.index', [
            'provider' => Providers::of($business),
            'waiting' => $asks()->where('result', BookingAsk::WAITING)->orderBy('answer_by')->orderBy('id')->get(),
            'coming' => $asks()->where('result', BookingAsk::CONFIRMED)->whereHas('booking', $ahead)->orderBy('day')->orderBy('slot')->orderBy('id')->get(),
            'old' => $asks()->where('result', '!=', BookingAsk::WAITING)->where(fn ($q) => $q->where('result', '!=', BookingAsk::CONFIRMED)->orWhereDoesntHave('booking', $ahead))->orderByDesc('asked_at')->orderByDesc('id')->paginate((int) BookingRules::get('per_page')),
        ]);
    }

    public function show(string $number): Response
    {
        $id = (string) CurrentBusiness::get()->getKey();
        Bookings::settle((string) $this->find($id, $number)->getKey());
        $booking = $this->find($id, $number);
        $ask = $this->ask($id, $booking);
        $open = in_array($ask->result, BookingAsk::OPEN, true);
        $open && $booking->load(['photos', 'steps']);

        return response()->view('service_bookings::panel.show', ['booking' => $booking, 'ask' => $ask, 'open' => $open, 'mine' => $ask->result === BookingAsk::CONFIRMED])->header('Cache-Control', 'no-store, private');
    }

    public function confirm(Request $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'confirmed', fn (string $id, User $user) => Bookings::confirm($id, $number, $user));
    }

    public function decline(ReasonRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'declined', fn (string $id, User $user) => Bookings::decline($id, $number, $user, (string) $request->validated('reason')));
    }

    public function callOff(ReasonRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'called_off', fn (string $id, User $user) => Bookings::callOff($id, $number, $user, (string) $request->validated('reason')));
    }

    public function photo(string $number, string $photo): HttpResponse
    {
        $id = (string) CurrentBusiness::get()->getKey();
        $booking = $this->find($id, $number);
        abort_unless(in_array($this->ask($id, $booking)->result, BookingAsk::OPEN, true), 404);

        return BookingPhotos::show($booking, $photo);
    }

    private function find(string $businessId, string $number): ServiceBooking
    {
        return ServiceBooking::query()->where('number', $number)->whereHas('asks', fn ($q) => $q->where('business_id', $businessId))->firstOrFail();
    }

    /** The last time this business was asked for it. */
    private function ask(string $businessId, ServiceBooking $booking): BookingAsk
    {
        return BookingAsk::query()->where('service_booking_id', $booking->getKey())->where('business_id', $businessId)->orderByDesc('asked_at')->orderByDesc('id')->firstOrFail();
    }

    /** @param callable(string, User): ServiceBooking $do */
    private function act(Request $request, string $number, string $done, callable $do): RedirectResponse
    {
        $back = redirect()->route('panel.service_bookings.show', $number);

        try {
            $do((string) CurrentBusiness::get()->getKey(), $request->user());
        } catch (BookingException $e) {
            return $back->withErrors(['booking' => $e->userMessage()]);
        }

        return $back->with('success', __('service_booking.done.'.$done));
    }
}
