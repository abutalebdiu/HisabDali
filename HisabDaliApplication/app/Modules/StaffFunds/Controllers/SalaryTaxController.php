<?php

namespace App\Modules\StaffFunds\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\MonthClose;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\StaffFunds\Controllers\Concerns\SaysNo;
use App\Modules\StaffFunds\Models\StaffTaxCard;
use App\Modules\StaffFunds\Models\StaffTaxDeposit;
use App\Modules\StaffFunds\Models\StaffTaxRow;
use App\Modules\StaffFunds\Requests\TaxCardRequest;
use App\Modules\StaffFunds\Requests\TaxMonthRequest;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\SalaryTax;
use App\Modules\StaffFunds\Support\TaxCards;
use App\Modules\StaffFunds\Support\TaxYears;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M79.10 Tax on salary: everybody, one employee with the sum line by line, the card, the month's tax by hand, and the certificate. Added by hand (batch 26). */
class SalaryTaxController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        SalaryLook::list('staff_funds');
        $business = CurrentBusiness::get();
        $month = SalaryTax::nextMonth($business);
        $now = TaxYears::of($month);
        $year = $this->year($request, $now);
        $kept = StaffTaxRow::query()->standing()->where('income_year', $year)->groupBy('employee_id')->selectRaw('employee_id, sum(pay_paisa) as pay, sum(tax_paisa) as tax')->toBase()->get()->keyBy(fn ($r) => (string) $r->employee_id);
        $people = $year === $now ? MonthClose::people($business, $month) : new \Illuminate\Database\Eloquent\Collection;
        // Those who have left since are listed with what was kept.
        $more = Employee::query()->with(['party', 'post'])->whereKey(array_values(array_diff($kept->keys()->all(), array_map('strval', $people->modelKeys()))))->get();

        return view('staff_funds::tax.index', [
            'on' => FundSettings::isOn($business, 'tax'), 'year' => $year, 'years' => $this->years($now), 'month' => $month, 'rules' => TaxYears::current($year), 'kept' => $kept,
            'rows' => $year === $now ? SalaryTax::overview($business, $month, $people) : [], 'more' => $more->sortBy(fn (Employee $e) => $e->displayName())->values(),
        ]);
    }

    public function show(Request $request, Employee $employee): View
    {
        SalaryLook::at($employee->load(['party', 'post', 'business', 'membership']));
        $business = CurrentBusiness::get();
        $month = SalaryTax::nextMonth($business);
        $year = TaxYears::of($month);

        return view('staff_funds::tax.show', [
            'employee' => $employee, 'on' => FundSettings::isOn($business, 'tax'), 'card' => StaffTaxCard::query()->where('employee_id', $employee->getKey())->first() ?? new StaffTaxCard, 'month' => $month, 'year' => $year, 'rules' => TaxYears::current($year),
            'sums' => SalaryTax::overview($business, $month, new \Illuminate\Database\Eloquent\Collection([$employee]))[(string) $employee->getKey()]['sums'] ?? null,
            'rows' => StaffTaxRow::query()->standing()->where('employee_id', $employee->getKey())->orderByDesc('month')->limit(24)->get(), 'years' => $this->years($year),
        ]);
    }

    public function save(TaxCardRequest $request, Employee $employee): RedirectResponse
    {
        return $this->step(route('panel.staff_funds.tax.show', $employee), fn () => TaxCards::save($employee, $request->card(), (string) $request->user()->getKey()), __('salary_tax.done.card', ['name' => $employee->displayName()]));
    }

    /** The tax of one line of an open sheet, by hand or as worked out again. */
    public function month(TaxMonthRequest $request, PayRun $run, PayLine $line): RedirectResponse
    {
        abort_unless((string) $line->pay_run_id === (string) $run->getKey() && $run->kind === 'salary', 404);

        return $this->step(route('panel.payroll.line', [$run, $line]), fn () => PayRuns::tax($run, $line, $request->amount(), $request->validated('tax_reason') ?: null, (string) $request->user()->getKey()), __('payroll.done.typed'));
    }

    /** What was paid and kept in an income year, month by month, with the challans; on paper. ?tin=1 prints the whole TIN (in the change log). */
    public function certificate(Request $request, Employee $employee): View
    {
        SalaryLook::at($employee->load(['party', 'post', 'business', 'membership']));
        $business = CurrentBusiness::get();
        $year = $this->year($request, TaxYears::of(Employees::today()));
        $rows = StaffTaxRow::query()->standing()->where('employee_id', $employee->getKey())->where('income_year', $year)->orderBy('month')->get();
        $card = StaffTaxCard::query()->where('employee_id', $employee->getKey())->first();
        $whole = $request->boolean('tin') && $card?->tin !== null;
        $lang = in_array($request->query('lang'), ['bn', 'en'], true) ? (string) $request->query('lang') : app()->getLocale();
        Audit::record('hr.fund.tax_certificate', $employee, summary: __('staff_funds.audit.tax_certificate', ['name' => $employee->auditLabel()], 'bn'), meta: ['year' => $year, 'whole_tin' => $whole], business: $business);

        return view('staff_funds::tax.certificate', [
            'employee' => $employee, 'business' => $business, 'year' => $year, 'rows' => $rows, 'lang' => $lang, 'layout' => ['language' => $lang] + PrintLayout::for($business, 'payslip'), 'card' => $card, 'whole' => $whole,
            'challans' => StaffTaxDeposit::query()->standing()->whereIn('month', $rows->pluck('month')->all())->orderBy('challan_on')->get()->groupBy('month'),
        ]);
    }

    private function year(Request $request, string $now): string
    {
        $year = $request->query('year');

        return is_string($year) && in_array($year, $this->years($now), true) ? $year : $now;
    }

    /** @return list<string> */
    private function years(string $now): array
    {
        $first = (int) substr($now, 0, 4);

        return array_map(fn (int $y) => TaxYears::of($y.'-07'), range($first, $first - (int) FundSettings::get('years_back') + 1));
    }
}
