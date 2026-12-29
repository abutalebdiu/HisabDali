<?php

namespace App\Modules\BakeGoods\Controllers;

use App\Modules\BakeGoods\Support\BakeException;
use App\Modules\BakeGoods\Support\BakeSettings;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M67 What a service refuses comes back to the form in plain words; days of a list. Added by hand (batch 40). */
trait BakeRefuses
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (BakeException $e) {
            // How much of each material a batch needs is the recipe: who may not read it hears only the names.
            $e->reason === 'short' && ! Access::allows('commerce.bakery.recipe.view') && $e = new BakeException('short_names', ['list' => $e->values['names']] + $e->values, $e->field, $e->words);

            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->with('error', $message);
        }
    }

    private function period(Request $request, string $start = 'this_month'): ReportPeriod
    {
        return ReportPeriod::fromRequest($request, $start);
    }

    /** ?day=, today when it is missing, wrong or ahead. */
    private function day(Request $request): string
    {
        $day = is_string($v = $request->query('day')) ? ReportPeriod::date($v) : null;

        return $day === null || $day > BakeSettings::today() ? BakeSettings::today() : $day;
    }
}
