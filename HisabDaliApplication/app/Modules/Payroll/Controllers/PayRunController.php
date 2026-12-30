<?php

namespace App\Modules\Payroll\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\Employees;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Payroll\Models\PayBonus;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Requests\PayChangeRequest;
use App\Modules\Payroll\Requests\PayReasonRequest;
use App\Modules\Payroll\Requests\PayTypedRequest;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\Payroll\Support\PayrollException;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Modules\Payroll\Support\Payslips;
use App\Modules\Payroll\Support\Structures;
use App\Modules\StaffMoney\Support\SalaryLook;
use App\Modules\StaffMoney\Support\StaffMoneyException;
use App\Modules\StaffMoney\Support\StaffPayments;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M79.05, M79.07 Pay runs: list, a new draft, the sheet, one employee's line, checking, approving, undoing, slips on paper and by SMS. Added by hand (batch 19). */
class PayRunController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $month = Carbon::parse(Employees::today())->startOfMonth()->subMonth()->format('Y-m');
        $months = [];

        // The last months whose salary is not made yet.
        for ($i = 0; $i < 6; $i++, $month = Carbon::parse($month.'-01')->subMonth()->format('Y-m')) {
            if (PayRun::query()->where('kind', 'salary')->where('month', $month)->whereIn('state', PayRun::LIVE)->doesntExist()) {
                $months[$month] = AttendanceBook::isClosed($business, $month);
            }
        }

        return view('payroll::payroll.index', [
            'runs' => PayRun::query()->where('state', '<>', PayRun::DROPPED)->with('bonus')->orderByDesc('month')->orderByDesc('created_at')->paginate((int) PayrollSettings::get('per_page')), 'months' => $months,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $month = is_string($request->input('month')) ? (string) BanglaInput::digits($request->input('month')) : '';

        if (preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return back()->withErrors(['month' => __('payroll.errors.month')]);
        }

        return $this->make($request, $month, null);
    }

    public function storeBonus(Request $request, PayBonus $bonus): RedirectResponse
    {
        return $this->make($request, (string) $bonus->month, $bonus);
    }

    public function show(Request $request, PayRun $run): View
    {
        abort_if($run->state === PayRun::DROPPED, 404);
        $business = CurrentBusiness::get();
        $run->load(['bonus', 'maker', 'checker', 'approver']);
        Payslips::looked($business, $run, __('payroll.audit.looked_run', ['title' => $run->title('bn')], 'bn'));
        $lines = $run->lines()->get();
        $data = [
            'run' => $run, 'lines' => $lines, 'business' => $business, 'paid' => $run->isApproved() ? StaffPayments::paidForRun($business, (string) $run->getKey()) : [],
            'look' => $lines->filter(fn (PayLine $l) => array_intersect(PayRuns::LOOK, array_column((array) $l->warnings, 'key')) !== [])->count(),
        ];

        if ($request->boolean('print')) {
            return view('payroll::payroll.print', $data);
        }

        return view('payroll::payroll.show', $data + ['needsOther' => PayRuns::needsOther($business, $run, (string) $request->user()->getKey()), 'payBy' => $run->kind === 'salary' ? $this->payBy($business, (string) $run->month) : null]);
    }

    /** The sheet as CSV. */
    public function csv(PayRun $run): StreamedResponse
    {
        abort_if($run->state === PayRun::DROPPED, 404);
        Audit::record('hr.payroll.exported', $run, summary: __('payroll.audit.exported', ['title' => $run->title('bn')], 'bn'), meta: ['rows' => $run->people]);

        return response()->streamDownload(function () use ($run) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            // Batch 26: the column of what was kept for tax and the provident fund stands only where something was.
            $kept = $run->kept_paisa > 0;
            $keys = ['number', 'name', 'post', 'gross', 'cut', ...($kept ? ['kept'] : []), 'advance', 'net', 'items'];
            \App\Support\Csv::put($out, array_map(fn ($k) => __('payroll.sheet.'.$k), $keys), escape: '');

            foreach ($run->lines()->get() as $line) {
                $items = implode('; ', array_map(fn ($i) => Payslips::itemName($i).' '.($i['side'] === 'earn' ? '' : '-').Money::toTaka((int) $i['amount']), (array) $line->items));
                // A name that starts like a formula stays a name in Excel.
                $text = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;
                \App\Support\Csv::put($out, [$text($line->number), $text($line->getAttribute('name')), $text($line->post), Money::toTaka($line->gross_paisa), Money::toTaka($line->cut_paisa), ...($kept ? [Money::toTaka($line->kept_paisa)] : []), Money::toTaka($line->advance_paisa), Money::toTaka($line->net_paisa), $text($items)], escape: '');
            }

            fclose($out);
        }, 'payroll-'.$run->month.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function line(PayRun $run, PayLine $line): View
    {
        $this->belongs($run, $line);
        $business = CurrentBusiness::get();
        $run->load('bonus');
        SalaryLook::at($line->employee()->with(['party', 'membership'])->firstOrFail());
        $structure = $run->isOpen() && $run->kind === 'salary' ? Structures::on($line->employee()->firstOrFail(), AttendanceBook::span((string) $run->month)[1]) : null;

        return view('payroll::payroll.line', [
            'run' => $run, 'line' => $line, 'structure' => $structure, 'settings' => PayrollSettings::of($business), 'days' => Payslips::data($line, app()->getLocale())['days'],
            'changes' => $run->handChanges()->where('employee_id', $line->employee_id)->with('writer')->get(), 'paid' => $run->isApproved() ? (StaffPayments::paidForRun($business, (string) $run->getKey())[(string) $line->employee_id] ?? 0) : 0,
        ]);
    }

    public function work(PayRun $run): RedirectResponse
    {
        return $this->do($run, fn () => PayRuns::work($run), 'worked');
    }

    public function typed(PayTypedRequest $request, PayRun $run, PayLine $line): RedirectResponse
    {
        $this->belongs($run, $line);

        return $this->do($run, fn () => PayRuns::typed($run, $line, $request->pieces(), $request->commission(), $request->validated('reason'), (string) $request->user()->getKey()), 'typed', $line);
    }

    public function change(PayChangeRequest $request, PayRun $run, PayLine $line): RedirectResponse
    {
        $this->belongs($run, $line);

        return $this->do($run, fn () => PayRuns::change($run, $line, (string) $request->validated('kind'), Money::toPaisa((string) $request->validated('amount')), (string) $request->validated('reason'), (string) $request->user()->getKey()), 'changed', $line);
    }

    public function unchange(Request $request, PayRun $run, PayLine $line, string $change): RedirectResponse
    {
        $this->belongs($run, $line);

        return $this->do($run, fn () => PayRuns::unchange($run, $line, $change, (string) $request->user()->getKey()), 'changed', $line);
    }

    public function check(Request $request, PayRun $run): RedirectResponse
    {
        return $this->do($run, fn () => PayRuns::check($run, (int) $request->input('version'), (string) $request->user()->getKey()), 'checked');
    }

    public function approve(Request $request, PayRun $run): RedirectResponse
    {
        return $this->do($run, fn () => PayRuns::approve($run, (int) $request->input('version'), $request->boolean('looked'), (string) $request->user()->getKey()), 'approved');
    }

    public function reverse(PayReasonRequest $request, PayRun $run): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->do($run, fn () => PayRuns::reverse($run, (string) $request->validated('reason'), (string) $request->user()->getKey()), 'reversed');
    }

    public function drop(PayRun $run): RedirectResponse
    {
        try {
            PayRuns::drop($run);
        } catch (PayrollException $e) {
            return redirect()->route('panel.payroll.show', $run)->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.payroll.index')->with('success', __('payroll.done.dropped'));
    }

    /** All slips of an approved run in one print. */
    public function slips(Request $request, PayRun $run): View
    {
        abort_unless($run->isApproved(), 404);
        $business = CurrentBusiness::get();
        Payslips::looked($business, $run, __('payroll.audit.looked_run', ['title' => $run->title('bn')], 'bn'));

        return view('payroll::slips.print', $this->paper($request, $run->lines()->where('gross_paisa', '>', 0)->with('run.bonus')->get()) + ['back' => route('panel.payroll.show', $run)]);
    }

    public function slip(Request $request, PayRun $run, PayLine $line): View
    {
        $this->belongs($run, $line);
        abort_unless($run->isApproved(), 404);
        SalaryLook::at($line->employee()->with(['party', 'membership'])->firstOrFail());

        return view('payroll::slips.print', $this->paper($request, collect([$line->load('run.bonus')])) + ['back' => route('panel.payroll.line', [$run, $line])]);
    }

    /** What an SMS to everybody would say and cost; nothing is sent here. */
    public function sms(PayRun $run): View
    {
        abort_unless($run->isApproved(), 404);

        return view('payroll::payroll.sms', ['run' => $run->load('bonus'), 'plan' => Payslips::smsPlan(CurrentBusiness::get(), $run)]);
    }

    public function sendSms(Request $request, PayRun $run): RedirectResponse
    {
        try {
            $out = Payslips::sendSms(CurrentBusiness::get(), $run, (string) $request->user()->getKey());
        } catch (PayrollException $e) {
            return redirect()->route('panel.payroll.sms', $run)->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.payroll.sms', $run)->with($out['sent'] > 0 ? 'success' : 'error', __('payroll.done.sms', ['sent' => Display::number($out['sent']), 'not_sent' => Display::number($out['not_sent'])]));
    }

    private function make(Request $request, string $month, ?PayBonus $bonus): RedirectResponse
    {
        try {
            $run = PayRuns::draft(CurrentBusiness::get(), $month, (string) $request->user()->getKey(), $bonus);
        } catch (PayrollException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.payroll.show', $run)->with('success', __('payroll.done.drafted', ['title' => $run->title()]));
    }

    private function do(PayRun $run, \Closure $do, string $done, ?PayLine $line = null): RedirectResponse
    {
        $to = $line === null ? redirect()->route('panel.payroll.show', $run) : redirect()->route('panel.payroll.line', [$run, $line]);

        try {
            $do();
        } catch (PayrollException $e) {
            // Something behind the figures has changed: show the new ones, to be checked again.
            if ($e->reason === 'moved') {
                PayRuns::work($run);
            }

            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (StaffMoneyException $e) {
            return $to->withErrors(['run' => $e->userMessage()]);
        } catch (PostingException $e) {
            return $to->withErrors(['run' => $e->message()]);
        }

        return $to->with('success', __('payroll.done.'.$done, ['title' => $run->title()]));
    }

    /** The last day the law (as we read it) gives for paying: so many working days after the month. */
    private function payBy(\App\Models\Business $business, string $month): string
    {
        $day = Carbon::parse(AttendanceBook::span($month)[1]);
        $off = AttendanceBook::daysOff($business, $day->toDateString(), $day->copy()->addDays(120)->toDateString());

        for ($n = (int) PayrollSettings::of($business)['pay_within_days'], $i = 0; $n > 0 && $i < 120; $i++) {
            array_key_exists($day->addDay()->toDateString(), $off) || $n--;
        }

        return $day->toDateString();
    }

    /** @param \Illuminate\Support\Collection<int, PayLine> $lines @return array<string, mixed> */
    private function paper(Request $request, \Illuminate\Support\Collection $lines): array
    {
        return Payslips::paper(CurrentBusiness::get(), $lines, in_array($request->query('lang'), ['bn', 'en'], true) ? (string) $request->query('lang') : app()->getLocale(), in_array($request->query('paper'), Payslips::PAPERS, true) ? (string) $request->query('paper') : 'a4');
    }

    private function belongs(PayRun $run, PayLine $line): void
    {
        abort_unless((string) $line->pay_run_id === (string) $run->getKey() && $run->state !== PayRun::DROPPED, 404);
    }
}
