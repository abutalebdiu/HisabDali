<?php

namespace App\Modules\ServiceBookings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\ServiceBookings\Requests\BookRequest;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingForm;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Support\KeptBooking;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\Storefront\Support\BuyerArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * M81.04 "বুক করুন" (/services/{slug}/book, PG-P33). The first form asks the
 * page again (GET) for who is free at that place and time; the second one
 * books. A visitor sees and fills in everything, logs in when they press
 * Book, and comes back to what they had written. Added by hand (batch 22).
 */
class BookController extends Controller
{
    public function create(Request $request, string $slug): Response
    {
        $item = Catalog::find($slug) ?? abort(404);

        return response()->view('service_bookings::site.book', BookingForm::of($request, $item) + ['taking' => (bool) ServiceSettings::get('open')])->header('Cache-Control', 'no-store, private');
    }

    public function store(BookRequest $request, string $slug): RedirectResponse
    {
        $user = $request->user();
        $data = $request->booking();
        $form = KeptBooking::address($slug, $data);

        if ($user === null || $user->mobile_verified_at === null) {
            KeptBooking::put($request, $slug, $data);
            $request->session()->put('url.intended', $form);

            return redirect()->route($user === null ? 'login' : 'mobile.prove')->with('status', __($user === null ? 'service_booking.login_first' : 'account_otp.prove_first'));
        }

        try {
            $booking = Bookings::place($user, $request->item(), $data, array_values((array) $request->file('photos', [])));
        } catch (BookingException $e) {
            return redirect()->to($form)->withInput($request->except('photos'))->withErrors([$e->field => $e->userMessage()]);
        }

        KeptBooking::forget($request);

        // The place is asked once (M03.10): the shop and the services know it from now on.
        if (BuyerArea::district() === null) {
            BuyerArea::pick($data['district'], $data['upazila']);
        }

        if ($request->boolean('remember')) {
            Addresses::remember($user, $data['district'], $data['upazila'], $data['address']);
        }

        return redirect()->route('services.booking', $booking->number)->with('status', __('service_booking.sent'));
    }
}
