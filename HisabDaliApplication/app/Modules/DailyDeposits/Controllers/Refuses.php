<?php

namespace App\Modules\DailyDeposits\Controllers;

use App\Modules\DailyDeposits\Support\DailyException;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Http\RedirectResponse;

/** Does it, or goes back with the words of what was refused. Added by hand (batch 21). */
trait Refuses
{
    private function doing(Closure $do, string $field = 'deposit'): RedirectResponse
    {
        try {
            return $do();
        } catch (DailyException|VoucherException|PostingException $e) {
            return back()->withInput()->withErrors([$e instanceof DailyException ? $e->field : $field => Deposits::words($e)]);
        }
    }
}
