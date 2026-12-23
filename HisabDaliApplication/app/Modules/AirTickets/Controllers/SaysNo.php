<?php

namespace App\Modules\AirTickets\Controllers;

use App\Modules\AirTickets\Support\TicketException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\SalonPackages\Support\PlanException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M44.04 A refusal goes back to the form with its words, at the box it is about and on top. Added by hand (batch 27). */
trait SaysNo
{
    /** @param Closure(): RedirectResponse $do */
    protected function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (TicketException|PlanException $e) {
            // PlanException: the customer could not be found or made (SalonPackages\Support\Buyers).
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }
}
