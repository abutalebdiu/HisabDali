<?php

namespace App\Modules\ServiceWarranty\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceWarranty\Models\WarrantyPhoto;
use App\Modules\ServiceWarranty\Requests\ClaimRequest;
use App\Modules\ServiceWarranty\Support\Claims;
use App\Modules\ServiceWarranty\Support\Pictures;
use App\Modules\ServiceWarranty\Support\Warranty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** M81.13 The buyer asks the provider to come again, from the page of the booking; somebody else's booking is not found (404). Added by hand (batch 24). */
class BuyerWarrantyController extends Controller
{
    public function ask(ClaimRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'asked', fn () => Claims::ask($request->user(), $number, (string) $request->validated('claim_words'), $request->photos(), (string) $request->validated('form_key')));
    }

    public function takeBack(Request $request, string $number, string $claim): RedirectResponse
    {
        return $this->act($request, $number, 'taken_back', fn () => Claims::takeBack($request->user(), $claim));
    }

    public function photo(Request $request, string $number, string $photo): Response
    {
        $root = Warranty::root(ServiceBooking::query()->findOrFail(Bookings::own($request->user(), $number)));

        return Pictures::show(WarrantyPhoto::query()->whereKey($photo)->whereHas('claim', fn ($q) => $q->where('service_booking_id', $root->getKey()))->value('file_path'));
    }

    /** Whatever was asked on the page of a free visit stands on the page of the first work. */
    private function act(Request $request, string $number, string $done, callable $do): RedirectResponse
    {
        $root = Warranty::root(ServiceBooking::query()->findOrFail(Bookings::own($request->user(), $number)));
        $back = redirect()->route('services.booking', $root->number);

        try {
            $do();
        } catch (BookingException $e) {
            return $back->withFragment('warranty')->withInput($request->except('claim_photos'))->withErrors([$e->field => $e->userMessage()]);
        }

        return $back->with('status', __('service_warranty.done.'.$done));
    }
}
