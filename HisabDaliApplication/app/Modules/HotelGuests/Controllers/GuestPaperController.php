<?php

namespace App\Modules\HotelGuests\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Requests\GuestPaperRequest;
use App\Modules\HotelGuests\Support\GuestPapers;
use App\Modules\HotelGuests\Support\PaperGate;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * M69.03 The identity paper of one guest, only while the gate is open. Who
 * checks guests in writes it; what is kept is read only with
 * service.hotel.guest.paper, and each look at a whole number or picture is
 * written down. Written by hand: one secret page of a person, not a list
 * (batch 41).
 */
class GuestPaperController extends Controller
{
    use GuestPages;

    public function edit(HotelGuest $hotelGuest): Response
    {
        return $this->page($hotelGuest, null);
    }

    /** The whole number, once, written in the log. */
    public function number(HotelGuest $hotelGuest): Response
    {
        $paper = $hotelGuest->paper ?? abort(404);

        return $this->doing(fn () => $this->page($hotelGuest, GuestPapers::number(self::business(), $paper)), self::stayUrl($hotelGuest->stay_id), false);
    }

    public function update(GuestPaperRequest $request, HotelGuest $hotelGuest): Response
    {
        $back = PaperGate::open(self::business()) ? route('panel.hotel_guests.paper', $hotelGuest) : self::stayUrl($hotelGuest->stay_id);

        return $this->doing(function () use ($request, $hotelGuest) {
            // Which pictures there are is known only to who may look.
            $see = Access::allows('service.hotel.guest.paper');
            $drop = $see ? array_values((array) ($request->validated('drop') ?? [])) : [];
            GuestPapers::save(self::business(), $hotelGuest, ['blind' => ! $see] + $request->validated(), $request->pictures(), $drop, (string) $request->user()->getKey());

            return redirect()->to(self::stayUrl($hotelGuest->stay_id))->with('success', __('hotel_papers.done.saved'));
        }, $back, false);
    }

    public function picture(HotelGuest $hotelGuest, string $picture): Response
    {
        return $this->doing(fn () => GuestPapers::show(self::business(), $hotelGuest->paper ?? abort(404), $picture), self::stayUrl($hotelGuest->stay_id), false);
    }

    /** For good; the form asks for a yes. Also while the gate is shut. */
    public function clear(Request $request, HotelGuest $hotelGuest): RedirectResponse
    {
        $to = redirect()->to(self::stayUrl($hotelGuest->stay_id));

        if (! $request->boolean('yes')) {
            return $to->with('error', __('hotel_papers.errors.yes'));
        }

        GuestPapers::clear($hotelGuest);

        return $to->with('success', __('hotel_papers.done.removed'));
    }

    private function page(HotelGuest $guest, ?string $number): Response
    {
        $gate = PaperGate::of(self::business());

        if ($gate === null) {
            return redirect()->to(self::stayUrl($guest->stay_id))->with('error', __('hotel_papers.closed'));
        }

        $guest->load(['party', 'stay.party', 'paper']);
        $guest->paper?->setRelation('guest', $guest);

        return response()->view('hotel_guests::paper', ['guest' => $guest, 'paper' => $guest->paper, 'gate' => $gate, 'number' => $number, 'see' => Access::allows('service.hotel.guest.paper')])->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
