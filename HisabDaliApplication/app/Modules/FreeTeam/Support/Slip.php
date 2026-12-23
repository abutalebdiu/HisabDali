<?php

namespace App\Modules\FreeTeam\Support;

use App\Models\Business;
use App\Modules\FreeTeam\Models\FreeTeamPayment;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;

/** M47.04 The words of a payment to copy into a message; nothing is sent by the software. Added by hand (batch 29). */
final class Slip
{
    public static function text(FreeTeamPayment $payment, Business $business): string
    {
        $run = $payment->run;

        return (string) __('free_team.slip.text', ['name' => $payment->person->name(), 'business' => $business->name, 'sum' => Money::show($payment->amount_paisa), 'date' => Display::date($run->paid_on), 'way' => (string) $run->account?->label()])
            .(filled($run->reference) ? ' '.__('free_team.slip.text_ref', ['ref' => $run->reference]) : '').' '.__('free_team.slip.text_number', ['number' => Display::digits((string) $payment->voucher->number)]);
    }
}
