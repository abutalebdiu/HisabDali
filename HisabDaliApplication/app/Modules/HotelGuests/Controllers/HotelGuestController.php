<?php

namespace App\Modules\HotelGuests\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Requests\HotelGuestRequest;
use App\Modules\HotelGuests\Support\GuestList;
use App\Modules\HotelGuests\Support\Guests;
use App\Modules\HotelGuests\Support\GuestSettings;
use App\Modules\HotelGuests\Support\PaperGate;
use App\Modules\HotelGuests\Support\TypedForm;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M69.03 The guest book: who was here on some days, print and Excel; one
 * guest more, change, delete, left earlier, form D. List and form started
 * from hisab:crud hotel_guests, then written by hand (batch 41). A name that
 * is looked for comes with a POST, so it stands in no address and no log of
 * the web server.
 */
class HotelGuestController extends Controller
{
    use GuestPages;

    /** ?period=today|…|custom&from=&to=, ?numbers=1, ?export=xlsx|csv|print */
    public function index(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request, 'today');
        $may = Access::allows('service.hotel.guest.paper') && PaperGate::open($business);
        $numbers = $may && $request->boolean('numbers');
        $most = (int) GuestSettings::get('list_days');
        $long = (int) $period->from->diffInDays($period->to) + 1 > $most;
        $guests = $long || $period->error !== null ? collect() : Guests::here($business, $period->from->toDateString(), $period->to->toDateString());
        $format = $request->query('export');

        if (in_array($format, ['xlsx', 'csv', 'print'], true) && ! $long && $period->error === null) {
            return GuestList::respond($business, $request->user(), $period, $guests, $numbers, $format);
        }

        $words = mb_substr(trim(is_string($request->request->get('q')) ? $request->request->get('q') : ''), 0, 60);
        $found = Guests::named($guests, $words);
        // What was found stands on one page: the next one would need the name in its address.
        $per = $words === '' ? (int) GuestSettings::get('per_page') : max(1, $found->count());
        $page = $words === '' ? max(1, (int) $request->query('page', 1)) : 1;
        $rows = new LengthAwarePaginator($found->forPage($page, $per)->values(), $found->count(), $per, $page, ['path' => route('panel.hotel_guests.index'), 'query' => $period->query()]);

        return response()->view('hotel_guests::hotel_guests.index', ['entry' => ReportRegistry::find(GuestList::REPORT), 'period' => $period, 'rows' => $rows, 'words' => $words, 'long' => $long ? $most : null, 'mayNumbers' => $may, 'numbers' => $numbers])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function create(HotelStay $stay): View|RedirectResponse
    {
        if ($stay->isOff()) {
            return redirect()->to(self::stayUrl($stay))->with('error', __('hotel_guests.errors.state', ['state' => $stay->stateLabel()]));
        }

        return $this->form($stay, null);
    }

    public function store(HotelGuestRequest $request, HotelStay $stay): Response
    {
        return $this->doing(function () use ($request, $stay) {
            Guests::add($stay, $request->validated(), (string) $request->user()->getKey());

            return $this->to($stay, 'added');
        }, route('panel.hotel_guests.create', $stay));
    }

    public function edit(HotelGuest $hotelGuest): View
    {
        return $this->form($hotelGuest->stay, $hotelGuest);
    }

    public function update(HotelGuestRequest $request, HotelGuest $hotelGuest): Response
    {
        return $this->doing(function () use ($request, $hotelGuest) {
            Guests::change($hotelGuest, $request->validated(), (string) $request->user()->getKey());

            return $this->to($hotelGuest->stay, 'changed');
        }, route('panel.hotel_guests.edit', $hotelGuest));
    }

    public function destroy(HotelGuest $hotelGuest): Response
    {
        return $this->doing(function () use ($hotelGuest) {
            Guests::remove($hotelGuest);

            return $this->to($hotelGuest->stay, 'removed');
        }, route('panel.hotel_guests.edit', $hotelGuest), false);
    }

    /** ?here=1: has not left after all. */
    public function left(Request $request, HotelGuest $hotelGuest): Response
    {
        return $this->doing(function () use ($request, $hotelGuest) {
            Guests::left($hotelGuest, $request->boolean('here'));

            return $this->to($hotelGuest->stay, $request->boolean('here') ? 'back' : 'left');
        }, self::stayUrl($hotelGuest->stay_id), false);
    }

    /** An empty day with undo=1 takes the mark back. */
    public function formD(Request $request, HotelGuest $hotelGuest): Response
    {
        $undo = $request->boolean('undo');
        $day = $undo ? null : $request->validate(['form_d_on' => ['required', ...FieldRules::businessDate()]], [], (array) __('hotel_guests.fields'))['form_d_on'];

        return $this->doing(function () use ($request, $hotelGuest, $day, $undo) {
            Guests::formD($hotelGuest, $day, (string) $request->user()->getKey());

            return $this->to($hotelGuest->stay, $undo ? 'form_d_undone' : 'form_d');
        }, self::stayUrl($hotelGuest->stay_id), false);
    }

    private function form(HotelStay $stay, ?HotelGuest $guest): View
    {
        TypedForm::bring();
        $stay->load(['operation', 'party', 'nights.room.type', 'allNights.room.type']);

        return view('hotel_guests::hotel_guests.'.($guest === null ? 'create' : 'edit'), ['stay' => $stay, 'guest' => $guest, 'first' => $guest === null ? Guests::of($stay)->isEmpty() : $guest->is_first, 'rooms' => $stay->rooms(), 'open' => PaperGate::open(self::business()), 'title' => Display::digits($stay->code())]);
    }

    private function to(HotelStay $stay, string $done): RedirectResponse
    {
        return redirect()->to(self::stayUrl($stay))->with('success', __('hotel_guests.done.'.$done));
    }
}
