<?php

namespace App\Modules\FarmerCredits\Controllers;

use App\Modules\FarmerCredits\Support\FarmerException;
use App\Modules\Sales\Support\SalesForms;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Back to the form with the words of a refusal, those of sales, stock and lots too. Added by hand (batch 36). */
trait RefusesFarmer
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (FarmerException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }
}
