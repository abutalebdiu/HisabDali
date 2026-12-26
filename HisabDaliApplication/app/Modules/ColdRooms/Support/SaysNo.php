<?php

namespace App\Modules\ColdRooms\Support;

use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M61 The pages of the cold storage say in plain words why something was refused, beside the field when there is one; also what a sale refuses (a let-off or a debt above the limit). Added by hand (batch 37). */
trait SaysNo
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (ColdException|SalesException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }
}
