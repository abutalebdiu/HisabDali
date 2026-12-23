<?php

namespace App\Modules\StaffFunds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Labour\Support\WageBook;
use App\Modules\StaffFunds\Controllers\Concerns\SaysNo;
use App\Modules\StaffFunds\Models\StaffPfMember;
use App\Modules\StaffFunds\Models\StaffPfRow;
use App\Modules\StaffFunds\Requests\FundMoneyRequest;
use App\Modules\StaffFunds\Requests\UndoRequest;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\PfBook;
use App\Modules\StaffFunds\Support\ProvidentFund;
use App\Modules\StaffFunds\Support\ServiceTime;
use App\Modules\StaffFunds\Support\StaffFundException;
use App\Modules\Payroll\Support\PayrollException;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Modules\Ledger\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M79.10 The provident fund: the register, who takes part, money in and out, one member's statement. Added by hand (batch 26). */
class ProvidentFundController extends Controller
{
    use SaysNo;

    public function index(): View
    {
        SalaryLook::list('staff_funds');
        $business = CurrentBusiness::get();
        $register = PfBook::register($business);
        $set = FundSettings::of($business);
        $today = Employees::today();
        $in = $register['rows']->filter(fn (array $r) => $r['member'] !== null)->map(fn (array $r) => (string) $r['employee']->getKey())->all();
        $others = Employee::query()->where('state', '<>', Employee::LEFT)->whereKeyNot($in)->with('party')->get()->sortBy(fn (Employee $e) => $e->displayName())
            ->map(fn (Employee $e) => ['employee' => $e, 'months' => ServiceTime::months($e, $today)])->values();
        $accounts = StaffBook::moneyAccounts();
        // The last presses that can be taken back here; a voucher also from its own page.
        $batches = StaffPfRow::query()->standing()->whereIn('kind', ['interest', 'moved', 'opening'])->selectRaw('batch, kind, min(place) as place, max(voucher_id::text) as voucher_id, max(day) as day, count(distinct employee_id) as people, sum(case when place = \'books\' or kind <> \'moved\' then abs(own_paisa + business_paisa) else 0 end) as amount, max(created_at) as at')
            ->groupBy('batch', 'kind')->orderByRaw('max(created_at) desc')->limit(10)->toBase()->get();

        return view('staff_funds::pf.index', $register + ['set' => $set, 'on' => (int) $set['pf_on'] === 1, 'others' => $others, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => $today, 'keys' => [(string) Str::uuid7(), (string) Str::uuid7()], 'batches' => $batches]);
    }

    /** print=1 is the page for paper. */
    public function show(Request $request, Employee $employee): View
    {
        SalaryLook::at($employee->load(['party', 'post', 'business', 'membership']));
        $business = CurrentBusiness::get();
        $today = Employees::today();

        return view($request->boolean('print') ? 'staff_funds::pf.print' : 'staff_funds::pf.show', [
            'employee' => $employee, 'business' => $business, 'book' => PfBook::statement($employee), 'held' => ProvidentFund::balance($employee), 'fund' => ProvidentFund::inFund($employee), 'members' => StaffPfMember::query()->where('employee_id', $employee->getKey())->orderBy('from_on')->get(),
            'leave' => ProvidentFund::leave($employee, $today), 'percent' => FundSettings::vested(FundSettings::of($business), ServiceTime::years($employee, $today)), 'today' => $today, 'keys' => [(string) Str::uuid7(), (string) Str::uuid7()],
        ]);
    }

    public function join(FundMoneyRequest $request, Employee $employee): RedirectResponse
    {
        return $this->step(route('panel.staff_funds.pf.show', $employee), fn () => PfBook::join($employee, $request->day(), (string) $request->user()->getKey()), __('staff_funds.done.joined', ['name' => $employee->displayName()]));
    }

    /** The ticked ones from one day on; who cannot is named. */
    public function joinMany(FundMoneyRequest $request): RedirectResponse
    {
        $done = 0;
        $out = [];

        foreach (Employee::query()->whereKey((array) $request->validated('people'))->with(['party', 'business'])->orderBy('id')->get() as $employee) {
            try {
                PfBook::join($employee, max($request->day(), $employee->joined_on->toDateString()), (string) $request->user()->getKey());
                $done++;
            } catch (StaffFundException|PayrollException) {
                $out[] = $employee->displayName();
            }
        }

        return redirect()->route('panel.staff_funds.pf.index')->with('success', trim(__('staff_funds.done.joined_many', ['count' => Display::number($done)]).' '.($out === [] ? '' : __('staff_funds.done.left_out', ['names' => implode(', ', $out)]))));
    }

    public function stop(FundMoneyRequest $request, Employee $employee): RedirectResponse
    {
        return $this->step(route('panel.staff_funds.pf.show', $employee), fn () => PfBook::stop($employee, $request->day(), (string) $request->user()->getKey()), __('staff_funds.done.stopped', ['name' => $employee->displayName()]));
    }

    public function opening(FundMoneyRequest $request, Employee $employee): RedirectResponse
    {
        return $this->step(route('panel.staff_funds.pf.show', $employee), fn () => PfBook::opening($employee, $request->paisa('own'), $request->paisa('business'), $request->place(), $request->day(), $request->key(), (string) $request->user()->getKey()), __('staff_funds.done.opening'));
    }

    public function paid(FundMoneyRequest $request, Employee $employee): RedirectResponse
    {
        return $this->step(route('panel.staff_funds.pf.show', $employee), fn () => PfBook::paidByFund($employee, $request->paisa('own'), $request->paisa('business'), $request->day(), $request->note(), $request->key(), (string) $request->user()->getKey()), __('staff_funds.done.paid'));
    }

    public function interest(FundMoneyRequest $request): RedirectResponse
    {
        return $this->step(route('panel.staff_funds.pf.index'), fn () => PfBook::interest(CurrentBusiness::get(), $request->place(), $request->paisa('amount'), $request->day(), $request->note(), $request->key(), (string) $request->user()->getKey()), fn (int $n) => __('staff_funds.done.interest', ['count' => Display::number($n)]));
    }

    public function move(FundMoneyRequest $request): RedirectResponse
    {
        return $this->step(route('panel.staff_funds.pf.index'), fn () => PfBook::moveOut(CurrentBusiness::get(), (string) $request->validated('account_id'), $request->day(), $request->note(), $request->key(), (string) $request->user()->getKey()), fn (int $sum) => __('staff_funds.done.moved', ['amount' => Money::show($sum)]));
    }

    public function undoRows(UndoRequest $request, string $batch): RedirectResponse
    {
        return $this->step(route('panel.staff_funds.pf.index'), fn () => PfBook::undoBatch(CurrentBusiness::get(), $batch, (string) $request->validated('reason'), (string) $request->user()->getKey()), __('staff_funds.done.rows_undone'));
    }
}
