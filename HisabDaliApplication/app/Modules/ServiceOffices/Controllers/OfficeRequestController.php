<?php

namespace App\Modules\ServiceOffices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceOffices\Models\OfficeRequest;
use App\Modules\ServiceOffices\Requests\OfficeWhyRequest;
use App\Modules\ServiceOffices\Support\OfficeRequests;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Offers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as Shown;

/** M81.16 A booking that waits inside an office: for the one who asked and for those who approve, nobody else. Added by hand (batch 48). */
class OfficeRequestController extends Controller
{
    use Office;

    public function show(Request $request, string $office, string $ask): Response
    {
        $row = $this->row($request, $office, $ask);
        $price = null;

        if ($row->state === OfficeRequest::WAITING && $row->provider !== null) {
            // The price of now: the yes is to what this page shows.
            $item = ServiceItem::query()->open()->with(['category', 'options' => fn ($q) => $q->where('is_active', true)])->find($row->service_item_id);
            $option = $item?->options->first(fn ($o) => (string) $o->getKey() === (string) $row->service_option_id);
            $price = $item === null || ($option === null && $item->options->isNotEmpty()) || ! Provider::query()->bookable()->whereKey($row->service_provider_id)->exists() ? null : Offers::quote($row->provider, $item, $option, $row->quantity);
        }

        return $this->page('request', ['ask' => $row, 'price' => $price]);
    }

    public function approve(Request $request, string $office, string $ask): RedirectResponse
    {
        $this->office($request, $office, 'approve');
        $row = $this->row($request, $office, $ask);
        $seen = $request->input('seen');

        return $this->act(fn () => OfficeRequests::approve($request->user(), (string) $row->getKey(), is_string($seen) ? $seen : ''), __('service_offices.done.approved'),
            fn (ServiceBooking $b) => redirect()->route('account.service_offices.bookings.show', [$office, $b->number]), route('account.service_offices.requests.show', [$office, $ask]));
    }

    public function refuse(OfficeWhyRequest $request, string $office, string $ask): RedirectResponse
    {
        $this->office($request, $office, 'approve');
        $row = $this->row($request, $office, $ask);

        return $this->act(fn () => OfficeRequests::refuse($request->user(), (string) $row->getKey(), $request->validated('why')), __('service_offices.done.refused'), route('account.service_offices.requests.show', [$office, $ask]));
    }

    public function takeBack(Request $request, string $office, string $ask): RedirectResponse
    {
        $row = $this->row($request, $office, $ask);

        return $this->act(fn () => OfficeRequests::takeBack($request->user(), (string) $row->getKey()), __('service_offices.done.taken_back'), route('account.service_offices.requests.show', [$office, $ask]));
    }

    public function photo(Request $request, string $office, string $ask, string $n): Shown
    {
        $path = ((array) $this->row($request, $office, $ask)->photos)[(int) $n] ?? null;
        abort_if($path === null || ! BookingPhotos::disk()->exists($path), 404);

        return BookingPhotos::disk()->response($path, 'photo.jpg', ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function row(Request $request, string $office, string $ask): OfficeRequest
    {
        [, $me] = $this->office($request, $office);
        $row = OfficeRequest::query()->with(['item', 'option', 'place.contact', 'asker', 'answerer', 'provider', 'booking'])->where('service_office_id', $office)->findOrFail($ask);
        abort_unless($me->seesAll() || (string) $row->asked_by === (string) $me->user_id, 404);

        return $row;
    }
}
