<?php

namespace App\Modules\ChargingGarage\Controllers;

use App\Modules\ChargingGarage\Support\Bill;
use App\Modules\ChargingGarage\Support\ChargingException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M40.04 Does it, or goes back with the words of what was refused. Added by hand (batch 26). */
trait Refuses
{
    private function doing(Closure $do, string $field = 'form'): RedirectResponse
    {
        try {
            return $do();
        } catch (ChargingException|VoucherException|PostingException $e) {
            return back()->withInput()->withErrors([$e instanceof ChargingException ? $e->field : $field => Bill::words($e)]);
        }
    }

    /** @return list<string> */
    private function formats(Request $request, string $key): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find($key));
    }

    /** @return array<string, string> accounts money can go to, cash first */
    private function accounts(): array
    {
        return Bill::accounts((string) CurrentBusiness::id())->mapWithKeys(fn ($a) => [(string) $a->getKey() => $a->label()])->all();
    }
}
