<?php

namespace App\Modules\Vouchers\Controllers\Concerns;

use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Http\RedirectResponse;

/**
 * Turns a refusal of the voucher engine, the posting service or the stock
 * service into the form's message: under the field the refusal names, or
 * at the top of the page. Any other error is not ours and goes on.
 */
trait ShowsVoucherRefusals
{
    /** @param array<string, string> $fieldMap engine field => form field */
    protected function refused(\Throwable $e, array $fieldMap = []): RedirectResponse
    {
        $message = Vouchers::message($e);

        if ($message === null) {
            throw $e;
        }

        $back = back()->withInput();
        $field = $e instanceof VoucherException ? $e->field() : null;

        if ($field !== null) {
            return $back->withErrors([$fieldMap[$field] ?? $field => $message]);
        }

        return $back->with('error', $message)->with('error_link', \App\Modules\MessMoney\Support\MonthGate::link($e)); // batch 51
    }
}
