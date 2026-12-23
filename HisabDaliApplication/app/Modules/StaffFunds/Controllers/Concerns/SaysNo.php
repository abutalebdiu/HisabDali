<?php

namespace App\Modules\StaffFunds\Controllers\Concerns;

use App\Modules\Ledger\Support\PostingException;
use App\Modules\Payroll\Support\PayrollException;
use App\Modules\StaffFunds\Support\StaffFundException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M79.10 A step that may be refused: back to the form with the words, or on with "done". Added by hand (batch 26). */
trait SaysNo
{
    /** @param Closure(): mixed $do @param string|Closure(mixed): string $done text of the message */
    private function step(string $to, Closure $do, string|Closure $done, ?string $bag = null): RedirectResponse
    {
        try {
            $result = $do();
        } catch (StaffFundException|PayrollException $e) {
            return redirect()->to($to)->withInput()->withErrors([$e->field => $e->userMessage()], $bag ?? 'default');
        } catch (VoucherException|PostingException $e) {
            return redirect()->to($to)->withInput()->withErrors(['fund' => (string) Vouchers::message($e)], $bag ?? 'default');
        }

        return redirect()->to($to)->with('success', $done instanceof Closure ? $done($result) : $done);
    }
}
