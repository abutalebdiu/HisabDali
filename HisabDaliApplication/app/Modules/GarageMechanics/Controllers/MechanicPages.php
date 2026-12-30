<?php

namespace App\Modules\GarageMechanics\Controllers;

use App\Models\Business;
use App\Modules\Budgets\Support\Months;
use App\Modules\GarageMechanics\Support\MechanicException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What the pages of M84.04 share. Added by hand (batch 47). */
trait MechanicPages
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
        } catch (MechanicException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }
    }

    private static function mayManage(): bool
    {
        return Access::allows('service.garage.wage.manage');
    }

    /** ?month=2026-12, never one to come and not older than five years */
    private static function month(Request $request): string
    {
        $month = Months::parse($request->query('month')) ?? Months::now();

        return $month <= Months::now() && $month >= Months::add(Months::now(), -60) ? $month : Months::now();
    }
}
