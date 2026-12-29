<?php

namespace App\Modules\HotelRooms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HotelRooms\Models\HotelRate;
use App\Modules\HotelRooms\Requests\HotelRateRequest;
use App\Modules\HotelRooms\Support\HotelSettings;
use App\Modules\HotelRooms\Support\Rates;
use App\Modules\HotelRooms\Support\RoomTypes;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M69.01 Prices of certain days, and a month with the price of each night. Written by hand (batch 41): the page is a month reckoned from three sources, and one form writes a price for several kinds of room. */
class HotelRateController extends Controller
{
    use RefusesHotel;

    /** ?month=2027-01 */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $month = is_string($m = $request->query('month')) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) === 1 ? $m : substr(HotelSettings::today(), 0, 7);
        $first = CarbonImmutable::parse($month.'-01');
        $types = RoomTypes::all($business)->load('rates');
        $days = [];

        for ($day = $first; $day->format('Y-m') === $month; $day = $day->addDay()) {
            $days[] = ['day' => $day, 'prices' => $types->mapWithKeys(fn ($t) => [(string) $t->getKey() => [$t, Rates::rateOf($t, $day)]])->all()];
        }

        return view('hotel_rooms::hotel_rates.index', ['types' => $types, 'days' => $days, 'first' => $first, 'rates' => Rates::all($business)]);
    }

    public function create(): View
    {
        return view('hotel_rooms::hotel_rates.form', ['rate' => new HotelRate, 'types' => RoomTypes::all(CurrentBusiness::get())]);
    }

    public function store(HotelRateRequest $request): Response
    {
        return $this->doing(function () use ($request) {
            $made = Rates::save(CurrentBusiness::get(), null, $request->values(), (string) $request->user()->getKey());

            return $this->toMonth($made->first(), 'ui.saved');
        });
    }

    public function edit(HotelRate $hotelRate): View
    {
        return view('hotel_rooms::hotel_rates.form', ['rate' => $hotelRate->load('type'), 'types' => collect()]);
    }

    public function update(HotelRateRequest $request, HotelRate $hotelRate): Response
    {
        return $this->doing(fn () => $this->toMonth(Rates::save(CurrentBusiness::get(), $hotelRate, $request->values(), (string) $request->user()->getKey())->first(), 'ui.updated'));
    }

    public function destroy(HotelRate $hotelRate): Response
    {
        Rates::delete($hotelRate);

        return redirect()->route('panel.hotel_rates.index')->with('success', __('ui.deleted', ['item' => $hotelRate->name]));
    }

    private function toMonth(HotelRate $rate, string $words): Response
    {
        return redirect()->route('panel.hotel_rates.index', array_filter(['month' => $rate->from_on?->format('Y-m')]))->with('success', __($words, ['item' => $rate->name]));
    }
}
