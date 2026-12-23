<?php

namespace App\Modules\ServiceBills\Controllers;

use App\Modules\ServiceBills\Models\ServiceBill;
use Illuminate\Http\Response;

/** M81.09 The same paper for both sides: no NID, no address of the buyer and no whole mobile number on it. Added by hand (batch 23). */
final class BillPaper
{
    public static function show(ServiceBill $bill, string $back): Response
    {
        return response()->view('service_bills::print', ['bill' => $bill->load(['lines', 'payments', 'booking.provider']), 'back' => $back])->header('Cache-Control', 'no-store, private');
    }
}
