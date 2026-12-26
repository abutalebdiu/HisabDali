<?php

namespace App\Modules\Serials\Controllers;

use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M63.01 A refusal goes back to the form with its words. Added by hand (batch 38). */
trait SerialRefuses
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->withErrors($e instanceof VoucherException ? [$e->field() ?? 'numbers' => $message] : [])->with('error', $message);
        }
    }
}
