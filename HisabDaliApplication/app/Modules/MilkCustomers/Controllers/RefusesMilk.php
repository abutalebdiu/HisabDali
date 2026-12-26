<?php

namespace App\Modules\MilkCustomers\Controllers;

use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\MilkCustomers\Support\MilkException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M58.05 What the pages of milk customers, rounds and bills refuse goes back to the form with its words. Added by hand (batch 36). */
trait RefusesMilk
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MilkException|LivestockException|LivestockBooksException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->with('error', $message);
        }
    }
}
