<?php

namespace App\Modules\PettyCash\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Documents\Support\RecordPhotoException;
use App\Modules\Documents\Support\RecordPhotos;
use App\Modules\Ledger\Support\Money;
use App\Modules\PettyCash\Models\PettyCashBox;
use App\Modules\PettyCash\Requests\StaffAdvanceRequest;
use App\Modules\PettyCash\Requests\StaffSettlementRequest;
use App\Modules\PettyCash\Support\PettyException;
use App\Modules\PettyCash\Support\PettySettings;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M13.17 Staff cash (SRS R1 Part 7 §7.6): who holds how much (1130 per
 * staff party, with their open advances and MSG-M13.17-02), give an
 * advance (SV), settle an advance with costs, change returned or extra
 * paid (SS). Reversal is on the voucher page (core.ledger.voucher.reverse);
 * an advance with a settlement cannot be reversed until the settlement is.
 * Added by hand.
 */
class StaffCashController extends Controller
{
    public function index(Request $request): View
    {
        $holdings = StaffCash::holdings();

        return view('petty_cash::staff_cash.index', [
            'holdings' => $holdings,
            'total' => array_sum(array_column($holdings, 'balance')),
            'advances' => StaffCash::openAdvances(),
        ]);
    }

    public function advanceForm(Request $request): View
    {
        $staff = StaffCash::staffOptions();
        $party = (string) $request->query('party', '');

        return view('petty_cash::staff_cash.advance', [
            'staff' => $staff,
            'party' => array_key_exists($party, $staff) ? $party : null,
            'sources' => MoneyAccounts::options(),
            'defaultSource' => $this->pettyAccountId(),
            'today' => PettySettings::today(),
        ]);
    }

    public function storeAdvance(StaffAdvanceRequest $request): RedirectResponse
    {
        try {
            $voucher = StaffCash::advance(CurrentBusiness::get(), $request->serviceData(), $request->user()?->getKey());
        } catch (\Throwable $e) {
            return $this->failed($e, 'amount');
        }

        return redirect()->route('panel.staff_cash.index')->with('success', __('petty_cash.flash.advanced', [
            'number' => $voucher->number, 'name' => (string) $voucher->party?->name, 'amount' => Money::show((int) $voucher->total_paisa),
        ]));
    }

    public function settleForm(Voucher $advance): View|RedirectResponse
    {
        abort_unless($advance->voucher_type === 'staff_advance', 404);
        $open = StaffCash::advanceOpen($advance);

        if ($open <= 0) {
            return redirect()->route('panel.staff_cash.index')->with('error', __('petty_cash.errors.advance_not_open'));
        }

        return view('petty_cash::staff_cash.settle', [
            'advance' => $advance->load('party'),
            'open' => $open,
            'openTaka' => Num::taka($open),
            'headings' => Account::query()->pickable()->headings('expense')
                ->whereNotIn('code', \App\Modules\IncomeExpense\Support\IncomeExpenseSettings::codes('not_offered.expense'))
                ->get()->mapWithKeys(fn (Account $a) => [(string) $a->id => $a->optionLabel()])->all(),
            'sources' => MoneyAccounts::options(),
            'defaultSource' => $this->pettyAccountId(),
            'rows' => max(3, count((array) old('lines', []))),
            'maxRows' => (int) PettySettings::get('settlement_lines_max'),
            'settlements' => $settlements = StaffCash::settlements($advance),
            'photoCounts' => RecordPhotos::counts(RecordPhotos::VOUCHER, $settlements->map(fn (Voucher $v) => (string) $v->getKey())->all()),
            'today' => PettySettings::today(),
        ]);
    }

    public function storeSettlement(StaffSettlementRequest $request, Voucher $advance): RedirectResponse
    {
        abort_unless($advance->voucher_type === 'staff_advance', 404);

        try {
            [$voucher, $dropped] = RecordPhotos::during(CurrentBusiness::get(), $request->receipts(), fn () => StaffCash::settle($advance, $request->serviceData(), $request->user()?->getKey()));
        } catch (RecordPhotoException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (\Throwable $e) {
            return $this->failed($e, 'returned_amount');
        }

        $left = StaffCash::advanceOpen($advance->refresh());

        return redirect()->route('panel.staff_cash.index')->with('success', __($left > 0 ? 'petty_cash.flash.part_settled' : 'petty_cash.flash.settled', [
            'number' => $voucher->number, 'name' => (string) $advance->party?->name, 'left' => Money::show($left),
        ]).($dropped === null ? '' : ' '.$dropped));
    }

    /** The first petty cash box's account: the default "from" and "into" (SRS defaults). */
    private function pettyAccountId(): ?string
    {
        $id = PettyCashBox::query()->orderBy('created_at')->value('account_id')
            ?? Account::query()->where('code', '1010')->value('id');

        return $id ? (string) $id : null;
    }

    private function failed(\Throwable $e, string $field): RedirectResponse
    {
        if ($e instanceof PettyException) {
            return back()->withInput()->withErrors([$e->field() => $e->userMessage()]);
        }

        if ($message = Vouchers::message($e)) {
            $key = $e instanceof VoucherException ? ($e->field() ?? $field) : $field;

            return back()->withInput()->withErrors([$key => $message]);
        }

        throw $e;
    }
}
