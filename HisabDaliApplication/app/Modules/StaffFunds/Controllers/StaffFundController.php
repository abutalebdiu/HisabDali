<?php

namespace App\Modules\StaffFunds\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Hr\Support\Employees;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\StaffFunds\Controllers\Concerns\SaysNo;
use App\Modules\StaffFunds\Requests\FundSettingsRequest;
use App\Modules\StaffFunds\Requests\UndoRequest;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\Gratuity;
use App\Modules\StaffFunds\Support\PfBook;
use App\Modules\StaffFunds\Support\TaxDeposits;
use App\Modules\StaffFunds\Support\TaxYears;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M79.10 The first page of tax, provident fund and gratuity, their rules, and taking a voucher of them back. Added by hand (batch 26). */
class StaffFundController extends Controller
{
    use SaysNo;

    private const TYPES = ['staff_tax_deposit', 'staff_fund_in', 'staff_fund_out', 'gratuity_set'];

    public function index(): View
    {
        SalaryLook::list('staff_funds');
        $business = CurrentBusiness::get();
        $register = PfBook::register($business);
        $gratuity = Gratuity::everybody($business, Employees::today());

        return view('staff_funds::index', [
            'set' => FundSettings::of($business), 'taxLeft' => array_sum(array_column(TaxDeposits::months($business), 'left')), 'taxYear' => TaxYears::current(TaxYears::of(Employees::today())),
            'pfHeld' => $register['sums']['held'], 'pfFund' => $register['sums']['fund'], 'aside' => (int) $gratuity->sum('set_aside'), 'due' => (int) $gratuity->sum('paisa'),
        ]);
    }

    /** One part at a time: ?part=tax, pf or gratuity. */
    public function settings(Request $request): View
    {
        $business = CurrentBusiness::get();
        $part = in_array($request->query('part'), FundSettings::PARTS, true) ? (string) $request->query('part') : FundSettings::PARTS[0];

        return view('staff_funds::settings', ['part' => $part, 'set' => FundSettings::of($business), 'allowances' => ['house' => __('payroll.items.allowance_house'), 'medical' => __('payroll.items.allowance_medical')] + PayItem::query()->where('kind', 'allowance')->orderBy('name')->pluck('name', 'id')->all(), 'taxYear' => TaxYears::current(TaxYears::of(Employees::today()))]);
    }

    public function save(FundSettingsRequest $request, string $part): RedirectResponse
    {
        FundSettings::save(CurrentBusiness::get(), $part, $request->settings());

        return redirect()->route('panel.staff_funds.settings', ['part' => $part])->with('success', __('staff_funds.done.settings', ['part' => __('staff_funds.parts.'.$part)]));
    }

    public function undo(UndoRequest $request, string $voucher): RedirectResponse
    {
        $row = Voucher::query()->whereKey($voucher)->whereIn('voucher_type', self::TYPES)->firstOrFail();
        $to = route(['staff_tax_deposit' => 'panel.staff_funds.deposits.index', 'gratuity_set' => 'panel.staff_funds.gratuity.index'][$row->voucher_type] ?? 'panel.staff_funds.pf.index');

        return $this->step($to, function () use ($row, $request) {
            VoucherAccess::assertMayTakeBack();

            return Vouchers::reverse($row, (string) $request->validated('reason'), (string) $request->user()->getKey());
        }, __('staff_funds.done.undone', ['number' => \App\Support\Display::digits((string) $row->number)]));
    }
}
