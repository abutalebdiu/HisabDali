<?php

namespace App\Modules\ServiceBills\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\BillOnline;
use App\Modules\ServiceBookings\Support\Bookings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** M81.09 The button "pay online" on the buyer's page of a booking: to the payment company with all that is left of the bill, never with a sum from the form. A bill is found only among the bookings of this person. Added by hand (batch 23). */
class BillOnlineController extends Controller
{
    public function pay(Request $request, string $number): RedirectResponse
    {
        /** @var User $user the "auth" middleware saw to it */
        $user = $request->user();
        $id = Bookings::own($user, $number);
        $page = route('services.booking', $number).'#bill';
        $data = $request->validate(['kind' => ['required', 'string', Rule::in([ServiceBill::WORK, ServiceBill::CANCEL])], 'gateway' => ['required', 'string', 'in:bkash,nagad,card,test']], [],
            ['gateway' => __('service_online.way'), 'kind' => __('service_online.bill')]);
        $bill = ServiceBill::query()->where('service_booking_id', $id)->where('kind', $data['kind'])->firstOrFail();

        try {
            $url = BillOnline::begin($bill, $data['gateway'], $user);
        } catch (OnlinePaymentException $e) {
            $own = 'service_online.errors.'.$e->reason;

            return redirect()->to($page)->withErrors(['online' => trans()->has($own) ? __($own) : $e->userMessage()]);
        }

        return $url === null ? redirect()->to($page)->with('success', __('service_online.already')) : redirect()->away($url);
    }
}
