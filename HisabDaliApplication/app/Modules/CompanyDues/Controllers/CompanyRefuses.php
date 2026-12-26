<?php

namespace App\Modules\CompanyDues\Controllers;

use App\Modules\CompanyDues\Support\CompanyException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M60.03 A refusal as words on the form it came from. Added by hand (batch 36). */
trait CompanyRefuses
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (CompanyException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->with('error', $message);
        }
    }
}
