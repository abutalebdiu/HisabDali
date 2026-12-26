<?php

namespace App\Modules\FatSales\Controllers;

use App\Modules\BuyerAdvances\Support\AdvanceException;
use App\Modules\DairyCows\Controllers\RefusesDairy;
use App\Modules\FatSales\Support\FatSaleException;
use App\Modules\Sales\Support\SalesException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M59.04 Back to the form with the words of a refusal: of a sale, of a booking, and those of the engine as on a dairy farm. Added by hand (batch 36). */
trait RefusesFatSale
{
    use RefusesDairy {
        doing as private doingDairy;
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $this->doingDairy($do);
        } catch (FatSaleException|AdvanceException|SalesException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }
    }
}
