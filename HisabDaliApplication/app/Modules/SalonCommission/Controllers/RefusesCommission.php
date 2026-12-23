<?php

namespace App\Modules\SalonCommission\Controllers;

use App\Modules\SalonCommission\Support\CommissionException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M42.04 A refusal goes back to the form, at the field it is about. Added by hand (batch 26). */
trait RefusesCommission
{
    /** @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (CommissionException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            return back()->withInput()->with('error', $message);
        }
    }
}
