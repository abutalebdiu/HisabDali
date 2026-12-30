<?php

namespace App\Modules\RestMenu\Controllers;

use App\Modules\BakeGoods\Support\BakeException;
use App\Modules\RestMenu\Support\MenuException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M82 What a service refuses comes back to the form in plain words. Added by hand (batch 46). */
trait MenuRefuses
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MenuException|BakeException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', Vouchers::message($e) ?? throw $e);
        }
    }
}
