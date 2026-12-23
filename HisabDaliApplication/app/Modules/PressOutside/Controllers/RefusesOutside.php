<?php

namespace App\Modules\PressOutside\Controllers;

use App\Modules\PressOutside\Support\OutsideException;
use App\Modules\Sales\Support\SalesForms;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M46.05 A refusal goes back to the form with its words. Added by hand (batch 29). */
trait RefusesOutside
{
    /** @param Closure(): RedirectResponse $do */
    protected function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (OutsideException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }
}
