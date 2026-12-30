<?php

namespace App\Modules\ServicePlans\Controllers;

use App\Modules\ServicePlans\Models\ServiceContract;
use Illuminate\Http\Response;

/** M81.16 The contract and a receipt on paper, the same for both sides; the mobile number is covered. Added by hand (batch 48). */
final class ContractPaper
{
    public static function contract(ServiceContract $c, string $back): Response
    {
        return response()->view('service_plans::print', ['c' => $c, 'payment' => null, 'back' => $back])->header('Cache-Control', 'no-store, private');
    }

    public static function receipt(ServiceContract $c, string $paymentId, string $back): Response
    {
        return response()->view('service_plans::print', ['c' => $c, 'payment' => $c->payments->whereNull('undone_at')->firstOrFail(fn ($p) => (string) $p->getKey() === $paymentId), 'back' => $back])->header('Cache-Control', 'no-store, private');
    }
}
