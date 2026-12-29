<?php

namespace App\Modules\HotelAgents\Controllers;

use App\Models\Business;
use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\SetOffs\Support\SetOffException;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;

/** What the pages of M69.05 share. Added by hand (batch 41). */
trait RefusesAgent
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Does it, or goes back to the form with the words of a refusal. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (HotelException|SetOffException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }
}
