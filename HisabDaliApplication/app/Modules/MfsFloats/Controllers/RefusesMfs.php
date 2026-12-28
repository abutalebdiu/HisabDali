<?php

namespace App\Modules\MfsFloats\Controllers;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsFloats\Support\MfsException;
use App\Modules\Sales\Support\SalesForms;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Back to the form with the words of a refusal, those of the books too. Added by hand (batch 39). */
trait RefusesMfs
{
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (MfsException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            return SalesForms::refused($e);
        }
    }

    /** "নিচে নামবে, তবুও লিখবেন?": back to the form, which then has a tick to write it all the same. */
    private static function belowZero(string $account, int $balance): RedirectResponse
    {
        return back()->withInput()->with('mfs_below', Access::allows('commerce.mfs_agent.float.view') ? __('mfs_floats.below', ['account' => $account, 'balance' => Money::signed($balance)]) : __('mfs_floats.below_plain', ['account' => $account])); // no sum for who may not see the floats
    }

    private static function business(): Business
    {
        return CurrentBusiness::get();
    }
}
