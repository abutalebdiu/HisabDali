<?php

namespace App\Modules\ServiceBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillPayment;
use App\Modules\ServiceBills\Requests\LetOffRequest;
use App\Modules\ServiceBills\Requests\TakeRequest;
use App\Modules\ServiceBills\Requests\UndoRequest;
use App\Modules\ServiceBills\Support\BillException;
use App\Modules\ServiceBills\Support\Bills;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** M81.09 The bill of a booking for the provider's people (/panel/service_bookings/{number}/bill): the paper, money taken, taken back, let off. Only bills of the open business. Added by hand (batch 23). */
class ProviderBillController extends Controller
{
    public function show(string $number): Response
    {
        return BillPaper::show($this->bill($number), route('panel.service_bookings.show', $number));
    }

    public function take(TakeRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, fn (ServiceBill $bill) => __('service_bill.done.taken', ['amount' => Money::show(
            Bills::take($bill, (string) $request->validated('method'), $request->paisa(), $request->validated('reference'), (string) $request->validated('form_key'), (string) $request->user()->getKey())->amount_paisa)]));
    }

    public function undo(UndoRequest $request, string $number, string $payment): RedirectResponse
    {
        return $this->act($number, function (ServiceBill $bill) use ($request, $payment) {
            $row = ServiceBillPayment::query()->where('service_bill_id', $bill->getKey())->whereKey($payment)->firstOrFail();
            Bills::undo($row, (string) $request->validated('undo_why'), (string) $request->user()->getKey());

            return __('service_bill.done.undone', ['amount' => Money::show($row->amount_paisa)]);
        });
    }

    public function letOff(LetOffRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, function (ServiceBill $bill) use ($request) {
            Bills::letOff($bill, $request->paisa(), (string) $request->validated('off_why'), (string) $request->user()->getKey(), (int) $request->validated('off_left'));

            return __('service_bill.done.let_off', ['amount' => Money::show($request->paisa())]);
        });
    }

    private function bill(string $number): ServiceBill
    {
        return ServiceBill::query()->where('business_id', CurrentBusiness::get()->getKey())->whereHas('booking', fn ($q) => $q->where('number', $number))->orderByDesc('issued_at')->firstOrFail();
    }

    /** @param Closure(ServiceBill): string $do */
    private function act(string $number, Closure $do): RedirectResponse
    {
        $bill = $this->bill($number);
        $back = redirect()->to(route('panel.service_bookings.show', $number).'#bill');

        try {
            return $back->with('success', $do($bill));
        } catch (BillException $e) {
            // A key that belongs to another bill is not sent again.
            return $back->withInput($e->reason === 'again' ? request()->except('form_key') : null)->withErrors([$e->field => $e->userMessage()]);
        }
    }
}
