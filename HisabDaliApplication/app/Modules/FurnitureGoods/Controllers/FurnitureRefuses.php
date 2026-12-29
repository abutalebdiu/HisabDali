<?php

namespace App\Modules\FurnitureGoods\Controllers;

use App\Modules\FurnitureGoods\Support\FurnitureException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M71 What a service refuses comes back to the form in plain words. Added by hand (batch 42). */
trait FurnitureRefuses
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (FurnitureException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->with('error', $message);
        }
    }
}
