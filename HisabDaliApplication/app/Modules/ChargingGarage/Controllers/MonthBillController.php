<?php

namespace App\Modules\ChargingGarage\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChargingGarage\Models\ChargingBill;
use App\Modules\ChargingGarage\Requests\BillsRequest;
use App\Modules\ChargingGarage\Requests\UndoRequest;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\ChargingGarage\Support\MonthBills;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M40.04 Bills of customers who pay by the month. Added by hand (batch 26). */
class MonthBillController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $month = ChargingSheetController::pastMonth($request->query('month'));

        return view('charging_garage::bills.index', ['month' => $month, 'waiting' => MonthBills::waiting($business, $month), 'made' => MonthBills::made($business, $month), 'accounts' => $this->accounts(), 'day' => ChargingSettings::billDay($business, $month), 'today' => ChargingSettings::today()]);
    }

    public function store(BillsRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $month = (string) $request->validated('month');
        $back = redirect()->route('panel.charging.bills', ['month' => $month]);
        [$rows, $wrong] = $request->picked();

        if ($rows === [] && $wrong === []) {
            return $back->withInput()->withErrors(['picked' => __('charging.errors.pick')]);
        }

        $out = MonthBills::many($business, $month, (string) $request->validated('day'), $rows, $request->validated('paid_by') === 'now', $request->validated('account_id'), (string) $request->user()->getKey());
        $wrong += $out['errors'];

        if ($wrong !== []) {
            // What was not made stays ticked with what was typed.
            $back->withInput(['picked' => array_keys($wrong)] + $request->except(['_token', 'picked']))->withErrors(collect($wrong)->mapWithKeys(fn (array $e, string $id) => ["rows.{$id}" => $e[1]])->all() + ['picked' => __('charging.some_failed', ['count' => Display::number(count($wrong))])]);
        }
        if ($out['made'] !== [] || $out['before'] > 0) {
            $back->with('success', $out['made'] === [] ? __('charging.done.bills_before') : __('charging.done.bills', ['count' => Display::number(count($out['made'])), 'sum' => Money::show(array_sum(array_map(fn (ChargingBill $b) => $b->amount_paisa, $out['made'])))]));
        }

        return $back;
    }

    public function show(ChargingBill $bill): View
    {
        $bill->load(['party', 'vehicle', 'voucher', 'creator:id,name']);

        return view('charging_garage::bills.show', ['bill' => $bill, 'owes' => PartyBalances::receivable((string) $bill->business_id, (string) $bill->party_id)]);
    }

    public function receipt(Request $request, ChargingBill $bill): View
    {
        abort_if($bill->voucher === null, 404);

        return ChargingLogController::paper($request, 'bill', $bill);
    }

    public function undo(UndoRequest $request, ChargingBill $bill): RedirectResponse
    {
        return $this->doing(function () use ($request, $bill) {
            VoucherAccess::assertMayTakeBack();
            MonthBills::undo($bill, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.charging.bills', ['month' => $bill->month()])->with('success', __('charging.done.undone'));
        }, 'reason');
    }
}
