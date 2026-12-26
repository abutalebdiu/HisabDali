<?php

namespace App\Modules\SiteCredits\Controllers;

use App\Modules\BuildGoods\Support\BuildException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\SiteCredits\Support\SiteException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Back to the form with the words of a refusal, those of sales and stock too. Added by hand (batch 38). */
trait RefusesSite
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (SiteException|BuildException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }
}
