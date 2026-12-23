<?php

namespace App\Modules\VehicleIncidents\Controllers;

use App\Modules\Ledger\Support\PostingException;
use App\Modules\VehicleIncidents\Support\IncidentException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Does it, or goes back with the words of what was refused. Added by hand (batch 24). */
trait RefusesIncident
{
    /** @param string $field the box where a refusal of the books stands */
    private function doing(Closure $do, string $field = 'incident', string $anchor = ''): RedirectResponse
    {
        try {
            return $do();
        } catch (IncidentException|VoucherException|PostingException $e) {
            return redirect()->to(url()->previous().$anchor)->withInput(request()->except(['photos']))
                ->withErrors([$e instanceof IncidentException && $e->field !== 'incident' ? $e->field : $field => $e instanceof IncidentException ? $e->userMessage() : (string) Vouchers::message($e)]);
        }
    }
}
