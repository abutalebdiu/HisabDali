<?php

namespace App\Modules\ServiceBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Support\Bookings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M81.09 The bill of a booking on paper, for the one who booked it and nobody else (/services/bookings/{number}/bill). Added by hand (batch 23). */
class BuyerBillController extends Controller
{
    public function show(Request $request, string $number): Response
    {
        $bill = ServiceBill::query()->where('service_booking_id', Bookings::own($request->user(), $number))->orderByDesc('issued_at')->firstOrFail();

        return BillPaper::show($bill, route('services.booking', $number));
    }
}
