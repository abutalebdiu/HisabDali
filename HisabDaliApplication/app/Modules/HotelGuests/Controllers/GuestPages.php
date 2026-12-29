<?php

namespace App\Modules\HotelGuests\Controllers;

use App\Models\Business;
use App\Modules\HotelGuests\Support\GuestException;
use App\Modules\HotelGuests\Support\TypedForm;
use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Sales\Support\SalesException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** M69.03 Does it, or goes back to the form with the words of what was refused; what was typed goes back encrypted (TypedForm). For the desk, the guest book and the papers. Added by hand (batch 41). */
trait GuestPages
{
    protected static function business(): Business
    {
        return CurrentBusiness::get();
    }

    /** The page of the booking; who may not open it goes back to the desk. */
    protected static function stayUrl(HotelStay|string $stay): string
    {
        return Access::allows('service.hotel.booking.view') ? route('panel.hotel_stays.show', $stay) : route('panel.hotel_desk.index');
    }

    /** @param Closure(): Response $do @param bool $keep whether the form comes back filled in; never for a paper */
    protected function doing(Closure $do, ?string $to = null, bool $keep = true): Response
    {
        try {
            return $do();
        } catch (GuestException|HotelException|SalesException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (OperationException $e) {
            [$field, $words] = ['form', $e->text()];
        }

        $back = $to === null ? back() : redirect()->to($to);
        $back = $keep ? TypedForm::keep($back, request()) : $back;
        assert($back instanceof RedirectResponse);

        return $back->withErrors([$field => $words])->with('error', $words);
    }
}
