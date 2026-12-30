<?php

namespace App\Modules\ServiceOffices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Requests\RefuseQuoteRequest;
use App\Modules\ServiceJobs\Support\JobPage;
use App\Modules\ServiceJobs\Support\Quotes;
use App\Modules\ServiceOffices\Support\OfficeRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * M81.16 Bookings of an office for its people: all of them for who approves,
 * pays or manages, only the own ones for anybody else. The one who asked does
 * the rest on the usual page of a booking; here a price is approved, and who
 * stands at the door of the place sees the code. Added by hand (batch 48).
 */
class OfficeBookingController extends Controller
{
    use Office;

    public function index(Request $request, string $office): Response
    {
        [$row, $me] = $this->office($request, $office);
        $place = $request->query('place');
        $place = is_string($place) && $row->places()->whereKey(\Illuminate\Support\Str::isUuid($place) ? $place : null)->exists() ? $place : null;

        return $this->page('bookings', [
            'bookings' => ServiceBooking::query()->with(['officePlace', 'officeAsker'])->where('service_office_id', $office)->when(! $me->seesAll(), fn ($q) => $q->where(fn ($w) => $w->where('user_id', $me->user_id)->orWhereHas('officePlace', fn ($p) => $p->where('contact_user_id', $me->user_id))))
                ->when($place, fn ($q) => $q->where('office_place_id', $place))->orderByDesc('created_at')->orderByDesc('id')->paginate((int) OfficeRules::get('per_page'))->withQueryString(),
            'places' => $row->places()->pluck('label', 'id')->all(), 'place' => $place,
        ]);
    }

    public function show(Request $request, string $office, string $number): Response
    {
        $booking = $this->booking($request, $office, $number);
        Bookings::settle((string) $booking->getKey());
        $booking = $booking->fresh(['officePlace.contact', 'officeAsker', 'provider', 'bills', 'photos']);
        $job = JobPage::buyer($booking);
        $user = $request->user();

        return $this->page('booking', ['booking' => $booking, 'job' => $job, 'atDoor' => (string) $booking->user_id === (string) $user->getKey() || (string) $booking->officePlace?->contact_user_id === (string) $user->getKey()]);
    }

    public function approve(Request $request, string $office, string $number, string $quote): RedirectResponse
    {
        $this->booking($request, $office, $number);

        return $this->act(fn () => Quotes::approve($request->user(), $number, $quote), __('service_job.done.quote_yes'), route('account.service_offices.bookings.show', [$office, $number]));
    }

    public function refuse(RefuseQuoteRequest $request, string $office, string $number, string $quote): RedirectResponse
    {
        $this->booking($request, $office, $number);

        return $this->act(fn () => Quotes::refuse($request->user(), $number, $quote, $request->validated('why')), __('service_job.done.quote_no'), route('account.service_offices.bookings.show', [$office, $number]));
    }

    private function booking(Request $request, string $office, string $number): ServiceBooking
    {
        [, $me] = $this->office($request, $office);
        $booking = ServiceBooking::query()->with('officePlace')->where('service_office_id', $office)->where('number', $number)->firstOrFail();
        abort_unless($me->seesAll() || in_array((string) $me->user_id, [(string) $booking->user_id, (string) $booking->officePlace?->contact_user_id], true), 404);

        return $booking;
    }
}
