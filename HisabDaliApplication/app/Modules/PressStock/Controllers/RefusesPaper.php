<?php

namespace App\Modules\PressStock\Controllers;

use App\Modules\PressRates\Support\PressException;
use App\Modules\PressStock\Support\PressStockException;
use App\Modules\Sales\Support\SalesForms;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M46.04 A refusal goes back to the form with its words. Added by hand (batch 29). */
trait RefusesPaper
{
    /** @param Closure(): RedirectResponse $do */
    protected function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (PressStockException|PressException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }
}
