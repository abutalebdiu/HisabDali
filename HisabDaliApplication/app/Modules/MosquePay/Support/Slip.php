<?php

namespace App\Modules\MosquePay\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosquePay\Models\MosquePayment;
use App\Support\Display;

/** M48.03 The words of a payment to copy into a message; nothing is sent by the software. Added by hand (batch 30). */
final class Slip
{
    public static function text(MosquePayment $payment, Business $business): string
    {
        $run = $payment->run;

        return (string) PayHouses::say('slip.text', ['name' => $payment->staff->name(), 'business' => $business->name, 'sum' => Money::show($payment->amount_paisa), 'date' => Display::date($run->paid_on), 'way' => (string) $run->account?->label()])
            .(filled($run->reference) ? ' '.PayHouses::say('slip.text_ref', ['ref' => $run->reference]) : '').' '.PayHouses::say('slip.text_number', ['number' => Display::digits((string) $payment->voucher->number)]);
    }
}
