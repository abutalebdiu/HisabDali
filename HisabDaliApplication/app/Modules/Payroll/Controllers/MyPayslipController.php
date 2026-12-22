<?php

namespace App\Modules\Payroll\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Modules\Payroll\Support\Payslips;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M79.07 An employee's own payslips with their own login. No permission is
 * asked: every line is looked for among the approved ones of the employee
 * behind the login, so another's is not found. Added by hand (batch 19).
 */
class MyPayslipController extends Controller
{
    public function index(): View
    {
        $me = $this->me();

        return view('payroll::slips.mine', [
            'me' => $me, 'lines' => $this->mine($me)->join('pay_runs', 'pay_runs.id', '=', 'pay_lines.pay_run_id')->orderByDesc('pay_runs.month')->orderByDesc('pay_runs.approved_at')->select('pay_lines.*')->with('run.bonus')->paginate((int) PayrollSettings::get('per_page')),
        ]);
    }

    public function show(string $line): View
    {
        $row = $this->mine($this->me())->with('run.bonus')->findOrFail($line);

        return view('payroll::slips.my_slip', ['line' => $row, 'slip' => Payslips::data($row, app()->getLocale())]);
    }

    public function print(Request $request, string $line): View
    {
        $row = $this->mine($this->me())->with('run.bonus')->findOrFail($line);
        $lang = in_array($request->query('lang'), ['bn', 'en'], true) ? (string) $request->query('lang') : app()->getLocale();

        return view('payroll::slips.print', Payslips::paper(CurrentBusiness::get(), collect([$row]), $lang, in_array($request->query('paper'), Payslips::PAPERS, true) ? (string) $request->query('paper') : 'a4') + ['back' => route('panel.my_payslips.show', $row)]);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<PayLine> */
    private function mine(Employee $me): \Illuminate\Database\Eloquent\Builder
    {
        return PayLine::query()->where('pay_lines.employee_id', $me->getKey())->where('pay_lines.gross_paisa', '>', 0)->whereHas('run', fn ($q) => $q->where('state', PayRun::APPROVED));
    }

    private function me(): Employee
    {
        return Employees::behind(CurrentBusiness::membership())?->load(['party', 'post']) ?? abort(404);
    }
}
