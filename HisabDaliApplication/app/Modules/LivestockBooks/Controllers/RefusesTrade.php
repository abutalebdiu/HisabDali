<?php

namespace App\Modules\LivestockBooks\Controllers;

use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M30.02 A refusal goes back to the form, at the field it is about. Added by hand (batch 25). */
trait RefusesTrade
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (LivestockBooksException|LivestockException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            return back()->withInput()->with('error', $message);
        }
    }
}
