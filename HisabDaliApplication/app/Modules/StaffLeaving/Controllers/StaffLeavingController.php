<?php

namespace App\Modules\StaffLeaving\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\AssetCare\Models\AssetAssignment;
use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\AssetCare\Support\Holders;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrException;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\StaffLeaving\Models\StaffLeaving;
use App\Modules\StaffLeaving\Requests\LeavingRequest;
use App\Modules\StaffLeaving\Requests\LeavingStepRequest;
use App\Modules\StaffLeaving\Support\LeavingException;
use App\Modules\StaffLeaving\Support\LeavingSettings;
use App\Modules\StaffLeaving\Support\Settlements;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StaffMoneyException;
use App\Modules\StaffMoney\Support\StaffPayments;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M79.11 Final settlements: the list, a new one, its sums, checking, approving, paying, undoing, the paper. Added by hand (batch 26). */
class StaffLeavingController extends Controller
{
    public function index(): View
    {
        $rows = StaffLeaving::query()->where('state', '<>', StaffLeaving::DROPPED)->with('employee.party')
            ->orderByRaw("case state when 'draft' then 0 when 'checked' then 0 when 'approved' then 1 else 2 end")->orderByDesc('last_day')->orderByDesc('number')->paginate((int) LeavingSettings::get('per_page'));

        return view('staff_leaving::leavings.index', [
            'rows' => $rows, 'paid' => Settlements::paid($rows->items()), 'confirmed' => LeavingSettings::isConfirmed(CurrentBusiness::get()),
            // Gone not long ago, and nothing made for that last day.
            'waiting' => Employee::query()->where('state', Employee::LEFT)->where('left_on', '>=', Carbon::parse(Employees::today())->subDays(120)->toDateString())
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('staff_leavings as s')->whereColumn('s.employee_id', 'employees.id')->whereColumn('s.last_day', 'employees.left_on')->whereIn('s.state', [...StaffLeaving::OPEN, StaffLeaving::APPROVED]))
                ->with('party')->orderByDesc('left_on')->limit(50)->get(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $id = $request->query('employee');
        $employee = is_string($id) && Str::isUuid($id) ? Employee::query()->with(['party', 'post'])->findOrFail($id) : null;
        $open = $employee === null ? null : StaffLeaving::query()->where('employee_id', $employee->getKey())->whereIn('state', StaffLeaving::OPEN)->first();

        if ($open !== null) {
            return redirect()->route('panel.staff_leaving.show', $open);
        }

        return view('staff_leaving::leavings.create', [
            'employee' => $employee, 'today' => Employees::today(), 'key' => (string) Str::uuid7(),
            'employees' => $employee !== null ? [] : Employee::query()->with('party')->get()->sortBy(fn (Employee $e) => [$e->isLeft() ? 1 : 0, $e->displayName()])
                ->mapWithKeys(fn (Employee $e) => [(string) $e->getKey() => $e->displayName().' ('.Display::digits($e->number).')'.($e->isLeft() ? ' · '.$e->stateLabel() : '')])->all(),
        ]);
    }

    public function store(LeavingRequest $request): RedirectResponse
    {
        $employee = Employee::query()->with('business')->findOrFail((string) $request->validated('employee_id'));

        return $this->doing(fn () => $this->to(Settlements::open($employee, $request->details(), $this->user()), 'opened'));
    }

    public function show(StaffLeaving $leaving): View
    {
        $leaving->load(['employee.party', 'employee.membership.role', 'employee.business', 'lines.changer', 'maker', 'checker', 'approver']);
        SalaryLook::at($leaving->employee);
        $business = CurrentBusiness::get();
        $accounts = $leaving->isApproved() ? StaffBook::moneyAccounts() : [];

        return view('staff_leaving::leavings.show', [
            'leaving' => $leaving, 'today' => Employees::today(), 'warnings' => $leaving->isOpen() ? Settlements::warnings($leaving, $leaving->lines) : [], 'look' => $leaving->isOpen() ? Settlements::look($leaving) : [], 'things' => Settlements::things($leaving),
            'owed' => StaffBook::owedTo($leaving->employee), 'out' => StaffBook::outOf($leaving->employee), 'paid' => Settlements::paid([$leaving])[(string) $leaving->getKey()], 'toPay' => Settlements::toPay($leaving),
            'needsOther' => Settlements::needsOther($business, $leaving, $this->user()), 'own' => $this->isOwn($leaving), 'confirmed' => LeavingSettings::isConfirmed($business), 'settings' => LeavingSettings::of($business),
            'accounts' => $accounts, 'account' => $accounts === [] ? null : WageBook::defaultPaymentAccount($accounts), 'key' => (string) Str::uuid7(),
        ]);
    }

    public function update(LeavingRequest $request, StaffLeaving $leaving): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Settlements::terms($leaving, $request->details(), $this->user()), 'terms'));
    }

    public function work(StaffLeaving $leaving): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Settlements::work($leaving), 'worked'));
    }

    public function change(LeavingStepRequest $request, StaffLeaving $leaving, string $line): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Settlements::change($leaving, $line, $request->taka('amount'), (bool) $request->validated('included'), $request->validated('reason'), $this->user()), 'changed'));
    }

    public function add(LeavingStepRequest $request, StaffLeaving $leaving): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Settlements::add($leaving, (string) $request->validated('new_key'), $request->taka('new_amount'), (string) $request->validated('new_name'), $this->user()), 'added'));
    }

    public function remove(StaffLeaving $leaving, string $line): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Settlements::remove($leaving, $line, $this->user()), 'removed'));
    }

    /** One press: the thing is back. */
    public function back(LeavingStepRequest $request, StaffLeaving $leaving, string $assignment): RedirectResponse
    {
        $row = Settlements::things($leaving->load('employee'))->firstWhere('id', $assignment);
        $row instanceof AssetAssignment || abort(404);

        return $this->doing(function () use ($request, $leaving, $row) {
            Holders::takeBack($row, ['at' => now(), 'state' => (string) $request->validated('thing_state'), 'value' => null, 'note' => null], $this->user());

            return $this->to($leaving, 'back');
        });
    }

    public function check(LeavingStepRequest $request, StaffLeaving $leaving): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Settlements::check($leaving, (int) $request->validated('version'), $this->user()), 'checked'));
    }

    public function approve(LeavingStepRequest $request, StaffLeaving $leaving): RedirectResponse
    {
        return $this->doing(fn () => $this->to(Settlements::approve($leaving, (int) $request->validated('version'), (bool) $request->validated('looked'), (string) $request->validated('day'), $this->user()), 'approved'));
    }

    /** Money given: the same payments as for salaries (M79.09). */
    public function pay(LeavingStepRequest $request, StaffLeaving $leaving): RedirectResponse
    {
        if (! $leaving->isApproved()) {
            return back()->withErrors(['leaving' => __('staff_leaving.errors.state', ['state' => __('staff_leaving.states.'.$leaving->state)])]);
        }

        return $this->doing(function () use ($request, $leaving) {
            Settlements::notOwn($leaving->employee()->with(['business', 'membership'])->firstOrFail(), $this->user());
            StaffPayments::pay(CurrentBusiness::get(), [(string) $leaving->employee_id => $request->taka('pay_amount')], ['account_id' => (string) $request->validated('account_id'), 'day' => (string) $request->validated('pay_day'), 'key' => (string) $request->validated('key'), 'reference' => $request->validated('reference'), 'note' => __('staff_leaving.label', ['number' => $leaving->number], 'bn')], $this->user());

            return $this->to($leaving, 'paid');
        }, ['amounts.'.$leaving->employee_id => 'pay_amount', 'amounts' => 'pay_amount', 'day' => 'pay_day']);
    }

    public function reverse(LeavingStepRequest $request, StaffLeaving $leaving): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(fn () => $this->to(Settlements::reverse($leaving, (string) $request->validated('reason'), $this->user()), 'reversed'), ['day' => 'reason']);
    }

    public function drop(StaffLeaving $leaving): RedirectResponse
    {
        return $this->doing(function () use ($leaving) {
            Settlements::drop($leaving);

            return redirect()->route('panel.staff_leaving.index')->with('success', __('staff_leaving.done.dropped'));
        });
    }

    /** On paper with places to sign: people sign with a pen, nobody signs in the app. */
    public function paper(Request $request, StaffLeaving $leaving): View
    {
        $lang = in_array($request->query('lang'), ['bn', 'en'], true) ? (string) $request->query('lang') : app()->getLocale();
        app()->setLocale($lang);
        $leaving->load(['employee.party', 'employee.business', 'employee.membership', 'lines']);
        SalaryLook::at($leaving->employee);
        /** @var Business $business */
        $business = CurrentBusiness::get();

        return view('staff_leaving::leavings.print', [
            'leaving' => $leaving, 'layout' => ['language' => $lang, 'show_signature' => false, 'footer_text' => ''] + PrintLayout::for($business, 'staff_leaving', paper: 'a4'), 'paid' => Settlements::paid([$leaving])[(string) $leaving->getKey()],
            'things' => Settlements::things($leaving), 'confirmed' => LeavingSettings::isConfirmed($business), 'lang' => $lang,
        ]);
    }

    private function isOwn(StaffLeaving $leaving): bool
    {
        try {
            Settlements::notOwn($leaving->employee, $this->user());

            return false;
        } catch (LeavingException) {
            return true;
        }
    }

    private function user(): string
    {
        return (string) auth()->id();
    }

    private function to(StaffLeaving $leaving, string $done): RedirectResponse
    {
        return redirect()->route('panel.staff_leaving.show', $leaving)->with('success', __('staff_leaving.done.'.$done, ['net' => Money::show($leaving->net_paisa)]));
    }

    /** @param array<string, string> $fields other names on the form */
    private function doing(Closure $do, array $fields = []): RedirectResponse
    {
        try {
            return $do();
        } catch (HrException $e) {
            // Marking somebody as left has one field here: the last day.
            return back()->withInput()->withErrors(['last_day' => $e->userMessage()]);
        } catch (LeavingException|StaffMoneyException|AssetCareException $e) {
            return back()->withInput()->withErrors([$fields[$e->field] ?? $e->field => $e->userMessage()]);
        } catch (PostingException $e) {
            return back()->withInput()->withErrors([$fields['day'] ?? 'day' => $e->message()]);
        }
    }
}
