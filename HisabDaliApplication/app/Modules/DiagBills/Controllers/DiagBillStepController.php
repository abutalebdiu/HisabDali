<?php

namespace App\Modules\DiagBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Requests\DiagBillStepRequest;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;

/** M77.02 The steps of a bill that is there; every one goes back to its page. Written by hand (batch 45). */
class DiagBillStepController extends Controller
{
    use DiagBillPages;

    public function take(DiagBillStepRequest $request, string $bill): RedirectResponse
    {
        return $this->on($bill, function (DiagBill $bill) use ($request) {
            $money = Bills::take($bill, $request->base() + ['paisa' => $request->paisa('paid'), 'day' => $request->validated('day')], (string) $request->user()->getKey());
            $owed = Bills::owed($bill);

            return __('diag_bills.done.'.($owed > 0 ? 'taken_owed' : 'taken'), ['sum' => Money::show($money->amount_paisa), 'owed' => Money::show($owed)]);
        });
    }

    public function less(DiagBillStepRequest $request, string $bill): RedirectResponse
    {
        return $this->on($bill, function (DiagBill $bill) use ($request) {
            Bills::less($bill, $request->base() + ['less' => (int) $request->paisa('less'), 'why' => $request->validated('less_why')], (string) $request->user()->getKey(), Access::allows('health.diagnostic.bill.manage'));

            return __('diag_bills.done.less');
        });
    }

    public function drop(DiagBillStepRequest $request, string $bill, string $line): RedirectResponse
    {
        return $this->on($bill, function (DiagBill $bill) use ($request, $line) {
            Bills::drop($bill->lines->firstWhere('id', $line) ?? abort(404), $request->base(), (string) $request->user()->getKey());

            return __('diag_bills.done.dropped');
        });
    }

    public function cancel(DiagBillStepRequest $request, string $bill): RedirectResponse
    {
        return $this->on($bill, function (DiagBill $bill) use ($request) {
            Bills::cancel($bill, $request->base() + ['why' => $request->validated('why')], (string) $request->user()->getKey());

            return __('diag_bills.done.cancelled');
        });
    }

    public function back(DiagBillStepRequest $request, string $bill): RedirectResponse
    {
        return $this->on($bill, fn (DiagBill $bill) => __('diag_bills.done.back', ['sum' => Money::show(Bills::back($bill, $request->base(), (string) $request->user()->getKey())->amount_paisa)]));
    }

    public function undo(DiagBillStepRequest $request, string $bill, string $money): RedirectResponse
    {
        return $this->on($bill, function (DiagBill $bill) use ($request, $money) {
            VoucherAccess::assertMayTakeBack();
            Bills::undoMoney($bill->money->firstWhere('id', $money) ?? abort(404), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return __('diag_bills.done.undone');
        });
    }

    /** @param \Closure(DiagBill): string $do the words that say it is done */
    private function on(string $id, \Closure $do): RedirectResponse
    {
        $bill = self::own($id);

        return $this->doing(fn () => redirect()->route('panel.diag_bills.show', $bill)->with('success', $do($bill)));
    }
}
