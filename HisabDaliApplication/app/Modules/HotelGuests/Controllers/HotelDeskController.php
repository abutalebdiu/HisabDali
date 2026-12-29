<?php

namespace App\Modules\HotelGuests\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HotelGuests\Requests\CheckInRequest;
use App\Modules\HotelGuests\Support\Guests;
use App\Modules\HotelGuests\Support\GuestSettings;
use App\Modules\HotelGuests\Support\PaperGate;
use App\Modules\HotelGuests\Support\TypedForm;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M69.03 The desk: who comes and leaves today, who is in the house, and the check-in. A process, written by hand (batch 41). No sum on these pages. */
class HotelDeskController extends Controller
{
    use GuestPages;

    public function index(): View
    {
        $business = self::business();
        $today = GuestSettings::today();
        $with = ['operation', 'party', 'nights.room.type'];
        $coming = Stays::query($business)->where('state', HotelStay::BOOKED)->where('arrive_on', '<=', $today)->with($with)->orderBy('arrive_on')->orderBy('created_at')->get();
        $here = Stays::query($business)->where('state', HotelStay::IN)->with($with)->get()->sortBy(fn (HotelStay $s) => $s->roomsLabel(), SORT_NATURAL)->values();

        return view('hotel_guests::desk.index', ['today' => $today, 'coming' => $coming, 'here' => $here, 'leaving' => $here->filter(fn (HotelStay $s) => $s->leave_on->toDateString() <= $today)->sortBy(fn (HotelStay $s) => $s->leave_on->toDateString())->values(),
            // Foreign guests whose form D is not marked as sent: stay => how many.
            'forms' => Guests::query((string) $business->getKey())->whereIn('stay_id', $here->modelKeys())->where('foreign', true)->whereNull('form_d_on')->groupBy('stay_id')->selectRaw('stay_id, count(*) as n')->pluck('n', 'stay_id')->all()]);
    }

    /** ?rows=4 shows more rows. */
    public function form(Request $request, HotelStay $stay): View|RedirectResponse
    {
        if ($stay->state !== HotelStay::BOOKED) {
            return redirect()->to(self::stayUrl($stay))->with($stay->state === HotelStay::IN ? 'success' : 'error', $stay->state === HotelStay::IN ? __('hotel_desk.done.in') : __('hotel_guests.errors.state', ['state' => $stay->stateLabel()]));
        }

        TypedForm::bring();
        $stay->load(['operation', 'party', 'nights.room.type']);
        $written = Guests::of($stay);
        $typed = is_array(old('guests')) ? count(old('guests')) : 0;
        $rows = min((int) GuestSettings::get('guests_max'), max($typed + (old('more') ? 1 : 0), $written->count(), min($stay->people(), (int) GuestSettings::get('rows')), (int) (is_numeric($request->query('rows')) ? $request->query('rows') : 1), 1));

        return view('hotel_guests::desk.checkin', ['stay' => $stay, 'guests' => $written, 'rows' => $rows, 'rooms' => $stay->rooms(), 'dirty' => Stays::roomsNow($stay)->filter(fn (HotelRoom $r) => $r->cleaning === HotelRoom::DIRTY), 'open' => PaperGate::open(self::business()), 'today' => GuestSettings::today()]);
    }

    public function checkIn(CheckInRequest $request, HotelStay $stay): Response
    {
        // One row more, without the script: nothing is written yet.
        if ($request->boolean('more')) {
            return TypedForm::keep(redirect()->route('panel.hotel_desk.form', $stay), $request);
        }

        return $this->doing(function () use ($request, $stay) {
            Guests::checkIn($stay, $request->details(), (string) $request->user()->getKey());

            return redirect()->to(self::stayUrl($stay))->with('success', __('hotel_desk.done.in'));
        }, route('panel.hotel_desk.form', $stay));
    }

    public function undo(Request $request, HotelStay $stay): Response
    {
        return $this->doing(function () use ($request, $stay) {
            Guests::undoCheckIn($stay, (string) $request->user()->getKey());

            return redirect()->to(self::stayUrl($stay))->with('success', __('hotel_desk.done.undone'));
        }, self::stayUrl($stay), false);
    }
}
