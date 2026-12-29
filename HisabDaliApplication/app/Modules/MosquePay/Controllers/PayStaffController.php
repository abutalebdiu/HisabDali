<?php

namespace App\Modules\MosquePay\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Requests\PayRequest;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\MosquePay\Support\PayHouses;
use App\Modules\MosquePay\Support\PaySettings;
use App\Modules\MosquePay\Support\Staff;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/** M48.03 The khatib, imam, muazzin and khadem: list, one person, adding and changing. Added by hand (batch 30). */
class PayStaffController extends Controller
{
    use PayPages;

    public function index(): View
    {
        $business = self::business();
        $id = (string) $business->getKey();
        $people = MosquePay::staff($id)->with(['party', 'rates'])->get()->sortBy(fn (MosqueStaff $s) => [PayHouses::place($s->post), $s->name()])->values();
        [$here, $left] = $people->partition(fn (MosqueStaff $s) => $s->isThere());
        $balances = MosquePay::balances($id, $people);
        $today = CarbonImmutable::parse(MosquePay::today());
        $own = MosquePay::own($business);
        // Months of now and before that nobody wrote yet.
        $written = $people->isEmpty() ? [] : \App\Modules\MosquePay\Models\MosqueWage::query()->withoutGlobalScope('business')->where('business_id', $id)->standing()->whereIn('month', [$today->format('Y-m'), $today->subMonthNoOverflow()->format('Y-m')])->distinct()->pluck('month')->all();

        return view('mosque_pay::index', [
            'here' => $here->values(), 'left' => $left->values(), 'balances' => $balances, 'total' => (int) array_sum(array_column($balances, 'owed')), 'own' => $own, 'manage' => self::mayManage(),
            'months' => $own && $here->isNotEmpty() ? array_values(array_diff([$today->subMonthNoOverflow()->format('Y-m'), $today->format('Y-m')], $written)) : [], 'today' => $today->toDateString(), 'monthStart' => $today->startOfMonth()->toDateString(),
            'lastMonth' => $own ? null : MosquePay::lastMonth($id), 'hr' => ! $own && Route::has('panel.employees.index') && Access::allows('hr.employee.view') ? route('panel.employees.index') : null, 'hint' => PayHouses::of($business) === PayHouses::MOSQUE && PaySettings::get('grades_hint'),
        ]);
    }

    public function store(PayRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $staff = Staff::add(self::business(), ['monthly' => $request->paisa('monthly')] + $request->validated(), (string) $request->user()->getKey(), $request->boolean('same'));

            return redirect()->to(PayHouses::route('person', $staff))->with('success', PayHouses::say('done.person', ['name' => $staff->name()]));
        }, PayHouses::route('index').'#add');
    }

    public function show(MosqueStaff $staff): View
    {
        $staff->load(['party', 'rates']);
        $business = self::business();
        $rows = (int) PaySettings::get('rows_on_page');

        return view('mosque_pay::person', [
            'staff' => $staff, 'balance' => MosquePay::balances((string) $business->getKey(), [$staff])[(string) $staff->getKey()], 'own' => MosquePay::own($business), 'manage' => self::mayManage(), 'mayUndo' => self::mayUndo(), 'today' => MosquePay::today(),
            'wages' => $staff->wages()->with('voucher')->orderByDesc('month')->orderByDesc('created_at')->limit($rows)->get(),
            'payments' => $staff->payments()->with(['run.account', 'run.fund', 'voucher'])->join('mosque_pay_runs', 'mosque_pay_runs.id', '=', 'mosque_payments.run_id')->orderByDesc('mosque_pay_runs.paid_on')->orderByDesc('mosque_payments.created_at')->select('mosque_payments.*')->limit($rows)->get(),
        ]);
    }

    public function update(PayRequest $request, MosqueStaff $staff): RedirectResponse
    {
        return $this->saved(fn () => Staff::change($staff, $request->validated()), $staff, '#change');
    }

    public function rate(PayRequest $request, MosqueStaff $staff): RedirectResponse
    {
        return $this->saved(fn () => Staff::rate($staff, (string) $request->validated('rate_from'), (int) $request->paisa('monthly'), (string) $request->user()->getKey()), $staff, '#rate');
    }

    public function leave(PayRequest $request, MosqueStaff $staff): RedirectResponse
    {
        return $this->saved(fn () => Staff::leave($staff, (string) $request->validated('until')), $staff, '#leave');
    }

    public function back(PayRequest $request, MosqueStaff $staff): RedirectResponse
    {
        return $this->saved(fn () => Staff::back($staff, (string) $request->validated('back')), $staff, '#leave');
    }

    private function saved(\Closure $do, MosqueStaff $staff, string $at): RedirectResponse
    {
        $page = PayHouses::route('person', $staff);

        return $this->doing(function () use ($do, $page) {
            $do();

            return redirect()->to($page)->with('success', PayHouses::say('done.saved'));
        }, $page.$at);
    }
}
