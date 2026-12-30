<?php

namespace App\Modules\MyBills\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Business;
use App\Modules\Documents\Support\RecordPhotoException;
use App\Modules\Documents\Support\RecordPhotos;
use App\Modules\Ledger\Support\Money;
use App\Modules\MyBills\Requests\MyBillRequest;
use App\Modules\MyBills\Support\BillList;
use App\Modules\MyBills\Support\MyBills;
use App\Modules\MyBills\Support\Today;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Requests\RunPaymentRequest;
use App\Modules\RecurringBills\Support\BillException;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillSettings;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M56.01 Bills of a person: what is to pay this month and the next (late
 * ones first), "paid", "none this time", stop, and what was paid before.
 * Written by hand and without a table: the bills are those of M13.13
 * (RecurringBills\Support\Bills), this is their simple front. Added by hand
 * (batch 34).
 */
class MyBillController extends Controller
{
    public function index(Request $request): View
    {
        $business = self::business();
        $today = CarbonImmutable::parse(BillSettings::today());
        $end = $today->endOfMonth()->toDateString();
        $loans = Today::loans($business, $request->user());
        $rows = collect(BillList::until($business, $today->startOfMonth()->addMonth()->endOfMonth()->toDateString(), $loans));
        $bills = RecurringBill::query()->orderByDesc('active')->orderBy('name')->get();

        return view('my_bills::index', ['late' => $rows->filter->late->values(), 'now' => $rows->filter(fn (object $r) => ! $r->late && $r->day <= $end)->values(), 'next' => $rows->filter(fn (object $r) => $r->day > $end)->values(),
            'paid' => RecurringBillRun::query()->where('status', RecurringBillRun::PAID)->whereBetween('paid_on', [$today->startOfMonth()->toDateString(), $end])->orderByDesc('paid_on')->limit(50)->get(),
            'bills' => $bills, 'loans' => $loans, 'manage' => self::manages()]);
    }

    public function create(Request $request): View
    {
        $kind = $request->query('kind');

        if (! in_array($kind, MyBills::KINDS, true) && blank(old('kind'))) {
            return view('my_bills::kinds');
        }

        $bill = new RecurringBill;
        $bill->forceFill(['bill_kind' => in_array($kind, MyBills::KINDS, true) ? $kind : (in_array(old('kind'), MyBills::KINDS, true) ? old('kind') : 'other'), 'amount_kind' => in_array($kind, ['electricity', 'water', 'card'], true) ? 'variable' : 'fixed', 'frequency' => 'monthly', 'ahead_days' => (int) MyBills::get('remind_start')]);

        return view('my_bills::form', ['bill' => $bill, 'places' => MyBills::places(), 'headings' => MyBills::headings(), 'loans' => $bill->bill_kind === 'instalment' && Today::loans(self::business(), $request->user())]);
    }

    public function store(MyBillRequest $request): RedirectResponse
    {
        try {
            MyBills::save(self::business(), null, $request->values(), (string) $request->user()->getKey());
        } catch (\Throwable $e) {
            return $this->failed($e, 'form', route('panel.my_bills.create', ['kind' => $request->input('kind')]));
        }

        return redirect()->route('panel.my_bills.index')->with('success', __('my_bills.done.saved'));
    }

    public function show(RecurringBill $bill): View
    {
        $today = BillSettings::today();
        $runs = $bill->runs()->with(['billVoucher', 'paidVoucher'])->orderByDesc('bill_date')->limit((int) MyBills::get('history'))->get()->map(fn (RecurringBillRun $run) => Bills::sync($run->setRelation('bill', $bill), null, $today));
        $next = BillList::next([$bill], CarbonImmutable::parse($today)->addYear()->toDateString())[(string) $bill->getKey()][0] ?? null;

        return view('my_bills::show', ['photos' => RecordPhotos::ofMany(RecordPhotos::BILL_RUN, $runs->map(fn (RecurringBillRun $run) => (string) $run->getKey())->all()), 'bill' => $bill->load(['expenseAccount', 'paymentAccount']), 'runs' => $runs, 'next' => $next, 'simple' => MyBills::isSimple($bill), 'manage' => self::manages(), 'vouchers' => Access::allows('core.ledger.expense.view')]);
    }

    public function edit(RecurringBill $bill): View|RedirectResponse
    {
        // Made on the page of M13.13 in a way this form does not know.
        if (! MyBills::isSimple($bill)) {
            return redirect()->route('panel.recurring_bills.edit', $bill);
        }

        return view('my_bills::form', ['bill' => $bill, 'places' => MyBills::places(), 'headings' => MyBills::headings(), 'loans' => false]);
    }

    public function update(MyBillRequest $request, RecurringBill $bill): RedirectResponse
    {
        abort_unless(MyBills::isSimple($bill), 404);

        try {
            MyBills::save(self::business(), $bill, $request->values(), (string) $request->user()->getKey());
        } catch (\Throwable $e) {
            return $this->failed($e, 'form', route('panel.my_bills.edit', $bill));
        }

        return redirect()->route('panel.my_bills.show', $bill)->with('success', __('my_bills.done.changed'));
    }

    /** Stop, or go on again. */
    public function active(Request $request, RecurringBill $bill): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];

        if ($on && ! $bill->active && MyBills::nameTaken((string) $bill->name, $bill)) {
            return redirect()->route('panel.my_bills.show', $bill)->with('error', __('my_bills.errors.name_taken'));
        }
        $on === (bool) $bill->active || MyBills::active(self::business(), $bill, $on, (string) $request->user()->getKey());

        return redirect()->route('panel.my_bills.show', $bill)->with('success', __('my_bills.done.'.($on ? 'on' : 'off')));
    }

    /** A bill whose day is still to come: paid already, or none this time. */
    public function early(Request $request, RecurringBill $bill): RedirectResponse
    {
        $v = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'skip' => ['nullable', 'boolean']]);
        $run = MyBills::early($bill, $v['day']);

        if ($run === null || ! $run->isOpen()) {
            return redirect()->route('panel.my_bills.index')->with('error', __('recurring_bills.errors.run_status'));
        }

        return ($v['skip'] ?? false) ? $this->skip($request, $run) : redirect()->route('panel.my_bills.runs.pay', $run);
    }

    public function pay(RecurringBillRun $run): View|RedirectResponse
    {
        $run = Bills::sync($run->load('bill.paymentAccount', 'billVoucher'));

        if (! $run->isOpen()) {
            return redirect()->route('panel.my_bills.show', $run->recurring_bill_id)->with('error', __('recurring_bills.errors.run_status'));
        }

        $sum = $run->openPaisa() ?? ($run->meta['estimated_paisa'] ?? $run->bill->estimated_paisa);
        $places = MyBills::places();
        $place = (string) ($run->bill->payment_account_id ?? Account::query()->where('code', (string) BillSettings::get('payment_account_default'))->value('id'));

        return view('my_bills::pay', ['run' => $run, 'sum' => $sum ? Num::taka((int) $sum) : null, 'places' => $places, 'place' => isset($places[$place]) ? $place : array_key_first($places), 'today' => BillSettings::today()]);
    }

    public function storePayment(RunPaymentRequest $request, RecurringBillRun $run): RedirectResponse
    {
        try {
            // Batch 51: photos of the bill, kept encrypted (DocumentStore).
            [$voucher, $left] = RecordPhotos::during(self::business(), $request->photos(), fn () => Bills::pay($run, $request->serviceData(), (string) $request->user()->getKey()), fn () => $run);
        } catch (RecordPhotoException $e) {
            return redirect()->route('panel.my_bills.runs.pay', $run)->withInput()->withErrors([$e->field => $e->userMessage()]);
        } catch (\Throwable $e) {
            return $this->failed($e, 'amount', route('panel.my_bills.runs.pay', $run));
        }

        return redirect()->route('panel.my_bills.index')->with('success', __('my_bills.done.paid', ['name' => $run->name, 'sum' => Money::show((int) $voucher->total_paisa)]).($left === null ? '' : ' '.$left));
    }

    public function skip(Request $request, RecurringBillRun $run): RedirectResponse
    {
        try {
            Bills::skip($run, (string) $request->user()->getKey());
        } catch (BillException $e) {
            return redirect()->route('panel.my_bills.index')->with('error', $e->userMessage());
        }

        return redirect()->route('panel.my_bills.index')->with('success', __('my_bills.done.skipped', ['name' => $run->name]));
    }

    private static function manages(): bool
    {
        return Access::allows('home.assistant.bill.manage');
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** A refused step: the words on the right field; other errors are thrown on. */
    private function failed(\Throwable $e, string $field, string $back): RedirectResponse
    {
        if ($e instanceof BillException) {
            return redirect()->to($back)->withInput()->withErrors([$e->field() => $e->userMessage()]);
        }

        if ($message = Vouchers::message($e)) {
            return redirect()->to($back)->withInput()->withErrors([$e instanceof VoucherException ? ($e->field() ?? $field) : $field => $message]);
        }

        throw $e;
    }
}
