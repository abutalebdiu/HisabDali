<?php

namespace App\Modules\ClothGoods\Controllers;

use App\Modules\ClothGoods\Support\ClothException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M62.01 What a service refuses comes back to the form in plain words. Added by hand (batch 37). */
trait ClothRefuses
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (ClothException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->with('error', $message);
        }
    }
}
