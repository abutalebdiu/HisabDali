<?php

namespace App\Modules\BookGoods\Controllers;

use App\Modules\BookGoods\Support\BookException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M66.01, M66.02 What a service refuses comes back to the form in plain words. Added by hand (batch 39). */
trait BookRefuses
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (BookException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->with('error', $message);
        }
    }
}
