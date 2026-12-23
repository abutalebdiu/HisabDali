<?php

namespace App\Modules\StaffFunds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Support\Employees;
use App\Modules\Labour\Support\WageBook;
use App\Modules\StaffFunds\Controllers\Concerns\SaysNo;
use App\Modules\StaffFunds\Models\StaffTaxDeposit;
use App\Modules\StaffFunds\Requests\TaxDepositRequest;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\TaxDeposits;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M79.10 Tax kept from salaries and handed to the government, month by month. Added by hand (batch 26). */
class TaxDepositController extends Controller
{
    use SaysNo;

    public function index(): View
    {
        SalaryLook::list('staff_funds');
        $accounts = StaffBook::moneyAccounts();
        $months = TaxDeposits::months(CurrentBusiness::get());

        return view('staff_funds::tax.deposits', [
            'months' => $months, 'open' => array_values(array_filter($months, fn (array $m) => $m['left'] > 0)), 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => Employees::today(), 'key' => (string) Str::uuid7(),
            'deposits' => StaffTaxDeposit::query()->with('voucher:id,number,voucher_date,status')->orderByDesc('created_at')->paginate((int) FundSettings::get('per_page')),
        ]);
    }

    public function store(TaxDepositRequest $request): RedirectResponse
    {
        return $this->step(route('panel.staff_funds.deposits.index'), fn () => TaxDeposits::add(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey()), __('salary_tax.done.deposit'));
    }
}
