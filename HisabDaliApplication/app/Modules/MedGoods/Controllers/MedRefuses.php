<?php

namespace App\Modules\MedGoods\Controllers;

use App\Modules\FeedGoods\Support\FeedGoodException;
use App\Modules\Lots\Support\LotException;
use App\Modules\MedGoods\Support\MedException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M83.01 What a service refuses comes back to the form in plain words. Added by hand (batch 46). */
trait MedRefuses
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MedException|FeedGoodException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->withErrors($e instanceof LotException ? ['lot_no' => $message] : [])->with('error', $message);
        }
    }
}
