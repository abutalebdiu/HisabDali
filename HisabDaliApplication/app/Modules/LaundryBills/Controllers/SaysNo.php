<?php

namespace App\Modules\LaundryBills\Controllers;

use App\Modules\LaundryBills\Support\BillException;
use App\Modules\LaundryClaims\Support\ClaimException;
use App\Modules\Pos\Support\PosException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\SalonPackages\Support\PlanException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M43.05 A refusal goes back to the form with its words, at the box it is about and on top. Also for LaundryClaims. Added by hand (batch 27). */
trait SaysNo
{
    /** @param Closure(): RedirectResponse $do */
    protected function trying(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (BillException|ClaimException|PlanException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (PosException $e) {
            [$field, $words] = [$e->field(), $e->userMessage()];
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }

        return back()->withInput()->withErrors([$field => $words])->with('error', $words);
    }
}
