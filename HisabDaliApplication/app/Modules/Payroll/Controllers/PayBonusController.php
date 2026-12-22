<?php

namespace App\Modules\Payroll\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\Employees;
use App\Modules\Payroll\Models\PayBonus;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Requests\PayBonusRequest;
use App\Modules\Payroll\Support\Bonuses;
use App\Modules\Payroll\Support\PayrollException;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Modules\Payroll\Support\Payslips;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M79.08 Bonuses: list, add, what it comes to for each, change, cancel; its own run is made at PayRunController. Added by hand (batch 19). */
class PayBonusController extends Controller
{
    public function index(): View
    {
        return view('payroll::pay_bonuses.index', ['bonuses' => PayBonus::query()->whereNull('cancelled_at')->with(['runs' => fn ($q) => $q->whereIn('state', PayRun::LIVE)])->orderByDesc('day')->orderByDesc('created_at')->paginate((int) PayrollSettings::get('per_page'))]);
    }

    public function create(): View
    {
        $rules = PayrollSettings::of(CurrentBusiness::get());

        return view('payroll::pay_bonuses.create', $this->form((new PayBonus)->forceFill(['min_months' => $rules['bonus_min_months'], 'shorter' => 'none', 'value' => 10000])));
    }

    public function store(PayBonusRequest $request): RedirectResponse
    {
        try {
            $bonus = Bonuses::add(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());
        } catch (PayrollException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.pay_bonuses.show', $bonus)->with('success', __('payroll.done.bonus_added', ['name' => $bonus->name]));
    }

    public function show(PayBonus $bonus): View
    {
        $business = CurrentBusiness::get();
        Payslips::looked($business, $bonus, __('payroll.audit.looked_run', ['title' => $bonus->name], 'bn'));

        return view('payroll::pay_bonuses.show', [
            'bonus' => $bonus, 'rows' => Bonuses::for($business, $bonus), 'used' => Bonuses::isUsed($bonus), 'run' => $bonus->runs()->whereIn('state', PayRun::LIVE)->first(),
            'closed' => $bonus->kind !== 'attendance' || AttendanceBook::isClosed($business, (string) $bonus->month),
        ]);
    }

    public function edit(PayBonus $bonus): View|RedirectResponse
    {
        if ($bonus->cancelled_at !== null || Bonuses::isUsed($bonus)) {
            return redirect()->route('panel.pay_bonuses.show', $bonus)->with('error', __('payroll.errors.'.($bonus->cancelled_at ? 'cancelled' : 'bonus_used')));
        }

        return view('payroll::pay_bonuses.edit', $this->form($bonus));
    }

    public function update(PayBonusRequest $request, PayBonus $bonus): RedirectResponse
    {
        try {
            Bonuses::change($bonus, $request->details());
        } catch (PayrollException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.pay_bonuses.show', $bonus)->with('success', __('payroll.done.bonus_changed'));
    }

    public function cancel(PayBonus $bonus): RedirectResponse
    {
        try {
            Bonuses::cancel($bonus);
        } catch (PayrollException $e) {
            return redirect()->route('panel.pay_bonuses.show', $bonus)->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.pay_bonuses.index')->with('success', __('payroll.done.bonus_cancelled', ['name' => $bonus->name]));
    }

    /** @return array<string, mixed> */
    private function form(PayBonus $bonus): array
    {
        return [
            'bonus' => $bonus, 'today' => Employees::today(),
            'people' => Employee::query()->where(fn ($q) => $q->where('state', '<>', Employee::LEFT)->orWhereIn('id', (array) $bonus->employee_ids))->with(['party', 'post'])->get()->sortBy(fn (Employee $e) => $e->displayName())->values(),
        ];
    }
}
