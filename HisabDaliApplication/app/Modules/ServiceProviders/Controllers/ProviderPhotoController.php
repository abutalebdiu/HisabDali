<?php

namespace App\Modules\ServiceProviders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use App\Modules\ServiceProviders\Support\ProviderPictures;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M81.10 The provider's photo: for everybody only when the provider ticked it, and for a buyer once the provider confirmed (Plan 08, safety). Added by hand (batch 23). */
class ProviderPhotoController extends Controller
{
    /** Minutes a browser may keep it. */
    private const KEEP = 10;

    public function show(string $slug): Response
    {
        $provider = Provider::query()->seen()->where('slug', $slug)->where('photo_public', true)->firstOrFail();

        return ProviderPictures::show(ProviderChecks::photo($provider), self::KEEP);
    }

    public function buyer(Request $request, string $number): Response
    {
        $booking = ServiceBooking::query()->where('user_id', $request->user()->getKey())->where('number', $number)->with('provider')->firstOrFail();
        abort_unless(self::mayBuyerSee($booking), 404);

        return ProviderPictures::show(ProviderChecks::photo($booking->provider), self::KEEP);
    }

    /** From the provider's yes until a week after the end (or the days of warranty, when they are more). */
    public static function mayBuyerSee(ServiceBooking $booking): bool
    {
        return $booking->provider !== null && ($booking->isGoingOn()
            || ($booking->state === ServiceBooking::DONE && $booking->done_at?->gt(now()->subDays(max(7, (int) $booking->warranty_days)))));
    }
}
