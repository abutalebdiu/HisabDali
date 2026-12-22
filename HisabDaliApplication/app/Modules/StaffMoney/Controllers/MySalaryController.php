<?php

namespace App\Modules\StaffMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\StaffMoney\Models\StaffAdvance;
use App\Modules\StaffMoney\Requests\StaffAdvanceRequest;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StaffMoneyException;
use App\Modules\StaffMoney\Support\StaffMoneySettings;
use App\Modules\StaffMoney\Support\StatementDays;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M79.09, M79.06 An employee's own book with his own login: what he is owed,
 * his advances, his statement, and asking for an advance where the business
 * has that on. Only the employee behind the login. Added by hand (batch 19).
 */
class MySalaryController extends Controller
{
    public function index(Request $request): View
    {
        $me = $this->me();
        [$from, $to] = StatementDays::of($request);
        $advances = StaffAdvance::query()->where('employee_id', $me->getKey())->with(['entries', 'planChanges'])->orderByDesc('created_at')->orderByDesc('number')->limit(50)->get();

        return view('staff_money::mine.index', [
            'me' => $me, 'owed' => StaffBook::owedTo($me), 'out' => StaffBook::outOf($me), 'from' => $from, 'to' => $to, 'book' => StaffBook::statement($me, $from, $to),
            'advances' => $advances, 'left' => Advances::left($advances), 'settings' => StaffMoneySettings::of(CurrentBusiness::get()), 'thisMonth' => substr(Employees::today(), 0, 7),
        ]);
    }

    public function ask(StaffAdvanceRequest $request): RedirectResponse
    {
        try {
            Advances::ask($this->me(), ['amount' => $request->amount(), 'months' => (int) ($request->validated('months') ?: 1), 'first_month' => (string) $request->validated('first_month'), 'reason' => $request->validated('reason')], (string) $request->user()->getKey());
        } catch (StaffMoneyException $e) {
            return redirect()->route('panel.my_salary.index')->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.my_salary.index')->with('success', __('staff_advances.done.asked'));
    }

    public function withdraw(Request $request, StaffAdvance $advance): RedirectResponse
    {
        abort_unless((string) $advance->employee_id === (string) $this->me()->getKey(), 404);

        try {
            Advances::withdraw($advance, (string) $request->user()->getKey());
        } catch (StaffMoneyException $e) {
            return redirect()->route('panel.my_salary.index')->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.my_salary.index')->with('success', __('staff_advances.done.withdrawn'));
    }

    private function me(): Employee
    {
        return Employees::behind(CurrentBusiness::membership())?->load(['party', 'post', 'business', 'membership.role']) ?? abort(404);
    }
}
