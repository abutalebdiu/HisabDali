<?php

namespace App\Modules\StaffMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\StaffMoney\Models\StaffAdvance;
use App\Modules\StaffMoney\Models\StaffAdvanceEntry;
use App\Modules\StaffMoney\Requests\StaffAdvanceRequest;
use App\Modules\StaffMoney\Requests\StaffAdvanceStepRequest;
use App\Modules\StaffMoney\Requests\StaffMoneySettingsRequest;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StaffMoneyException;
use App\Modules\StaffMoney\Support\StaffMoneySettings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M79.06 Advances to employees: the list, giving, requests, money back, a month put off, another instalment, cancelling, and the owner's rules. Added by hand (batch 19). */
class StaffAdvanceController extends Controller
{
    /** open = given with something left, asked, done = nothing left, other = refused, withdrawn, cancelled. */
    public const TABS = ['open', 'asked', 'done', 'other'];

    public function index(Request $request): View
    {
        SalaryLook::list('staff_advances');
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'open';
        $left = '(staff_advances.amount_paisa - coalesce((select sum(e.amount_paisa) from staff_advance_entries e where e.staff_advance_id = staff_advances.id and e.live), 0))';
        $query = StaffAdvance::query()->when($tab === 'asked', fn ($q) => $q->where('state', StaffAdvance::ASKED))
            ->when($tab === 'open', fn ($q) => $q->where('state', StaffAdvance::GIVEN)->whereRaw($left.' > 0'))->when($tab === 'done', fn ($q) => $q->where('state', StaffAdvance::GIVEN)->whereRaw($left.' = 0'))
            ->when($tab === 'other', fn ($q) => $q->whereIn('state', [StaffAdvance::REFUSED, StaffAdvance::WITHDRAWN, StaffAdvance::CANCELLED]));
        $rows = $query->with(['employee.party'])->orderByDesc('created_at')->orderByDesc('number')->paginate((int) StaffMoneySettings::get('per_page'))->withQueryString();

        return view('staff_money::advances.index', [
            'advances' => $rows, 'left' => Advances::left($rows->items()), 'tab' => $tab, 'asked' => StaffAdvance::query()->where('state', StaffAdvance::ASKED)->count(),
            'leftSum' => (int) StaffAdvance::query()->where('state', StaffAdvance::GIVEN)->toBase()->selectRaw('coalesce(sum('.$left.'), 0) as n')->value('n'),
        ]);
    }

    public function create(Request $request): View
    {
        $employee = is_string($request->query('employee')) && Str::isUuid($request->query('employee')) ? Employee::query()->with(['party', 'business'])->find($request->query('employee')) : null;
        $accounts = StaffBook::moneyAccounts();

        return view('staff_money::advances.create', [
            'employee' => $employee, 'employees' => Employee::query()->where('state', '!=', Employee::LEFT)->with('party')->get()->sortBy(fn (Employee $e) => $e->displayName())->mapWithKeys(fn (Employee $e) => [(string) $e->getKey() => $e->displayName().' ('.Display::digits($e->number).')'])->all(),
            'loose' => $employee === null ? 0 : max(0, Advances::loose($employee)), 'room' => $employee === null ? null : Advances::room($employee),
        ] + $this->form($accounts));
    }

    public function store(StaffAdvanceRequest $request): RedirectResponse
    {
        $employee = Employee::query()->with('business')->findOrFail((string) $request->validated('employee_id'));

        return $this->doing(function () use ($request, $employee) {
            $row = Advances::give($employee, ['amount' => $request->amount(), 'instalment' => $request->instalment(), 'first_month' => (string) $request->validated('first_month'), 'reason' => $request->validated('reason'), 'day' => (string) $request->validated('day'), 'account_id' => (string) $request->validated('account_id'), 'key' => (string) $request->validated('key')], (string) $request->user()->getKey());

            return $this->to($row, 'given');
        });
    }

    /** What stood on the books before gets a plan. */
    public function adopt(StaffAdvanceRequest $request): RedirectResponse
    {
        $employee = Employee::query()->with('business')->findOrFail((string) $request->validated('employee_id'));

        return $this->doing(fn () => $this->to(Advances::adopt($employee, $request->amount(), $request->instalment(), (string) $request->validated('first_month'), $request->validated('reason'), (string) $request->user()->getKey()), 'adopted'));
    }

    public function show(Request $request, StaffAdvance $advance): View
    {
        $advance->load(['employee.party', 'employee.business', 'employee.membership.role', 'account', 'entries.account', 'entries.writer', 'planChanges.user', 'asker', 'decider']);
        SalaryLook::at($advance->employee);
        $left = Advances::left([$advance])[(string) $advance->getKey()];

        return view('staff_money::advances.show', [
            'advance' => $advance, 'left' => $left, 'plan' => $advance->isGiven() ? Advances::plan($advance, $left) : [], 'back' => $advance->entries->where('live', true)->sum('amount_paisa'),
            'runs' => $advance->entries->where('kind', StaffAdvanceEntry::SALARY)->pluck('run_id')->unique()->mapWithKeys(fn ($id) => [(string) $id => \App\Modules\Payroll\Support\PayRuns::label((string) $id)])->all(),
            'room' => $advance->isAsked() ? Advances::room($advance->employee) : null, 'own' => $this->isOwn($advance, (string) $request->user()->getKey()),
        ] + $this->form(StaffBook::moneyAccounts()));
    }

    public function approve(StaffAdvanceRequest $request, StaffAdvance $advance): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Advances::approve($advance, ['amount' => $request->amount(), 'instalment' => $request->instalment(), 'first_month' => (string) $request->validated('first_month'), 'day' => (string) $request->validated('day'), 'account_id' => (string) $request->validated('account_id'), 'note' => $request->validated('note')], (string) $request->user()->getKey()), 'given'));
    }

    public function refuse(StaffAdvanceStepRequest $request, StaffAdvance $advance): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Advances::refuse($advance, (string) $request->validated('reason'), (string) $request->user()->getKey()), 'refused'));
    }

    public function back(StaffAdvanceStepRequest $request, StaffAdvance $advance): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Advances::payBack($advance, $request->taka('back_amount'), (string) $request->validated('account_id'), (string) $request->validated('back_day'), (string) $request->validated('key'), (string) $request->user()->getKey()), 'back'), ['amount' => 'back_amount', 'day' => 'back_day']);
    }

    public function undoBack(StaffAdvanceStepRequest $request, StaffAdvance $advance): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(fn () => $this->to(Advances::undoBack($advance, (string) $request->validated('entry_id'), (string) $request->validated('reason'), (string) $request->user()->getKey()), 'back_undone'));
    }

    public function putOff(StaffAdvanceStepRequest $request, StaffAdvance $advance): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Advances::putOff($advance, (string) $request->validated('month'), (string) $request->validated('reason'), (string) $request->user()->getKey()), 'put_off'));
    }

    public function replan(StaffAdvanceStepRequest $request, StaffAdvance $advance): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Advances::replan($advance, $request->taka('new_instalment'), (string) $request->validated('reason'), (string) $request->user()->getKey()), 'replanned'), ['instalment' => 'new_instalment']);
    }

    public function cancel(StaffAdvanceStepRequest $request, StaffAdvance $advance): RedirectResponse
    {
        if ($advance->state === StaffAdvance::GIVEN && ($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(fn () => $this->to(Advances::cancel($advance, (string) $request->validated('reason'), (string) $request->user()->getKey()), 'cancelled'));
    }

    public function settings(): View
    {
        return view('staff_money::advances.settings', ['settings' => StaffMoneySettings::of(CurrentBusiness::get())]);
    }

    public function saveSettings(StaffMoneySettingsRequest $request): RedirectResponse
    {
        StaffMoneySettings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.staff_advances.settings')->with('success', __('staff_advances.done.settings'));
    }

    /** @param array<string, string> $accounts @return array<string, mixed> */
    private function form(array $accounts): array
    {
        return ['accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => Employees::today(), 'thisMonth' => substr(Employees::today(), 0, 7), 'key' => (string) Str::uuid7()];
    }

    private function to(StaffAdvance $row, string $done): RedirectResponse
    {
        return redirect()->route('panel.staff_advances.show', $row)->with('success', __('staff_advances.done.'.$done));
    }

    private function isOwn(StaffAdvance $advance, string $userId): bool
    {
        try {
            Advances::notOwn($advance->employee, $userId);

            return false;
        } catch (StaffMoneyException) {
            return true;
        }
    }

    /** @param array<string, string> $fields other names on the form */
    private function doing(Closure $do, array $fields = []): RedirectResponse
    {
        try {
            return $do();
        } catch (StaffMoneyException $e) {
            return back()->withInput()->withErrors([$fields[$e->field] ?? $e->field => $e->userMessage()]);
        } catch (PostingException $e) {
            return back()->withInput()->withErrors([$fields['day'] ?? 'day' => $e->message()]);
        } catch (VoucherException $e) {
            // Batch 30 (M48.05): the fund of a mosque is short, or it is zakat money.
            return back()->withInput()->withErrors([$e->field() ?? 'fund_id' => $e->getMessage()]);
        }
    }
}
