<?php

namespace App\Modules\DiagReagents\Controllers;

use App\Models\Business;
use App\Modules\DiagReagents\Support\ReagentException;
use App\Modules\Lots\Support\LotException;
use App\Modules\SalonSupplies\Support\SupplyException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;

/** What the pages of M77.04 share: a refusal goes back to the form, at the field it is about. Added by hand (batch 45). */
trait ReagentPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (ReagentException|SupplyException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->withErrors($e instanceof LotException ? ['lot_no' => $message] : [])->with('error', $message);
        }
    }
}
