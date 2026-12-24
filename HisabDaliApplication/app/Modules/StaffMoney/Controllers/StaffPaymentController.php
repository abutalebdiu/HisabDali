<?php

namespace App\Modules\StaffMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\StaffMoney\Models\StaffPayment;
use App\Modules\StaffMoney\Requests\StaffAdvanceStepRequest;
use App\Modules\StaffMoney\Requests\StaffPaymentRequest;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StaffMoneyException;
use App\Modules\StaffMoney\Support\StaffPayments;
use App\Modules\StaffMoney\Support\StatementDays;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M79.09 Paying employees: the list, one or many at once (also from a salary sheet: ?run=), one payment, undoing it. Added by hand (batch 19). */
class StaffPaymentController extends Controller
{
    public function index(Request $request): View
    {
        SalaryLook::list('staff_payments');
        [$from, $to] = StatementDays::of($request);
        $query = StaffPayment::query()->whereBetween('paid_on', [$from, $to]);

        return view('staff_money::payments.index', [
            'payments' => (clone $query)->with(['employee.party', 'account'])->orderByDesc('paid_on')->orderByDesc('number')->paginate((int) \App\Modules\StaffMoney\Support\StaffMoneySettings::get('per_page'))->withQueryString(),
            'sum' => (int) (clone $query)->where('state', StaffPayment::DONE)->sum('amount_paisa'), 'from' => $from, 'to' => $to,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $id = fn (string $key) => is_string($request->query($key)) && Str::isUuid($request->query($key)) ? (string) $request->query($key) : null;
        [$runId, $one] = [$id('run'), $id('employee')];
        $accounts = StaffBook::moneyAccounts();
        $open = [];

        if ($runId !== null) {
            try {
                $open = array_filter(StaffPayments::openOfRun($business, $runId));
            } catch (StaffMoneyException $e) {
                return redirect()->route('panel.staff_book.index')->with('error', $e->userMessage());
            }
        }

        $rows = StaffBook::everybody($business)->map(fn (array $r) => $r + ['open' => $runId === null ? max(0, $r['owed']) : min($open[(string) $r['employee']->getKey()] ?? 0, max(0, $r['owed']))])
            ->filter(fn (array $r) => $one !== null ? (string) $r['employee']->getKey() === $one : $r['open'] > 0)->values();

        if ($one !== null) {
            $rows->isEmpty() && abort(404);
            SalaryLook::at($rows[0]['employee']->load('membership'));
        } else {
            SalaryLook::list('staff_payments');
        }

        return view('staff_money::payments.create', [
            'rows' => $rows, 'one' => $one !== null, 'runId' => $runId, 'runLabel' => $runId === null ? null : PayRuns::label($runId), 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts),
            'today' => Employees::today(), 'key' => (string) Str::uuid7(), 'nextMonth' => Advances::next(substr(Employees::today(), 0, 7)),
        ]);
    }

    public function store(StaffPaymentRequest $request): RedirectResponse
    {
        $more = $request->boolean('more') ? ['first_month' => (string) $request->validated('first_month')] : null;
        $amounts = $request->amounts();

        try {
            if ($more !== null) {
                $employee = Employee::query()->with('party')->findOrFail((string) array_key_first($amounts));
                $over = max(1, (int) reset($amounts) - max(0, StaffBook::owedTo($employee)));
                $more['instalment'] = Advances::instalment($over, (int) $request->validated('months'));
            }

            $done = StaffPayments::pay(CurrentBusiness::get(), $amounts, $request->details(), (string) $request->user()->getKey(), $more);
        } catch (StaffMoneyException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (PostingException $e) {
            return back()->withInput()->withErrors(['day' => $e->message()]);
        } catch (VoucherException $e) {
            // Batch 30 (M48.05): the fund of a mosque is short, or it is zakat money.
            return back()->withInput()->withErrors([$e->field() ?? 'fund_id' => $e->getMessage()]);
        }

        [$payments, $advance] = [$done['payments'], $done['advance']];
        $said = $done['again'] ? __('staff_payments.done.again') : ($payments->isEmpty() ? __('staff_advances.done.given') : __('staff_payments.done.paid', ['count' => Display::number($payments->count()), 'sum' => Money::show((int) $payments->sum('amount_paisa'))]).($advance === null ? '' : ' '.__('staff_payments.done.more', ['number' => Display::digits($advance->number)])));

        return redirect()->to(match (true) {
            $payments->isEmpty() => route('panel.staff_advances.show', $advance),
            $payments->count() === 1 => route('panel.staff_payments.show', $payments->first()),
            default => route('panel.staff_payments.index'),
        })->with('success', $said);
    }

    public function show(StaffPayment $payment): View
    {
        SalaryLook::at($payment->load(['employee.party', 'employee.membership', 'account', 'runs', 'writer', 'undoer'])->employee);

        return view('staff_money::payments.show', ['payment' => $payment, 'runs' => $payment->runs->map(fn ($r) => ['label' => PayRuns::label((string) $r->run_id), 'paisa' => $r->amount_paisa])]);
    }

    public function undo(StaffAdvanceStepRequest $request, StaffPayment $payment): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        try {
            StaffPayments::undo($payment, (string) $request->validated('reason'), (string) $request->user()->getKey());
        } catch (StaffMoneyException $e) {
            return back()->withInput()->withErrors(['reason' => $e->userMessage()]);
        } catch (PostingException $e) {
            return back()->withInput()->withErrors(['reason' => $e->message()]);
        }

        return redirect()->route('panel.staff_payments.show', $payment)->with('success', __('staff_payments.done.undone'));
    }
}
