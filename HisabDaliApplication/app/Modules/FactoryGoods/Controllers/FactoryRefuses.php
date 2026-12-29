<?php

namespace App\Modules\FactoryGoods\Controllers;

use App\Modules\FactoryGoods\Support\FactoryException;
use App\Modules\FactoryGoods\Support\FactorySettings;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M70 What a service refuses comes back to the form in plain words. Added by hand (batch 41). */
trait FactoryRefuses
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (FactoryException $e) {
            // How much of each material is needed is the list of materials: who may not read it hears only the names.
            $e->reason === 'short' && ! FactorySettings::seesBom() && $e = new FactoryException('short_names', ['list' => $e->values['names']] + $e->values, $e->field, $e->words);

            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->with('error', $message);
        }
    }
}
