<?php

namespace App\Modules\DiagBills\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Requests\DiagBillRequest;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagBills\Support\DiagBillSettings;
use App\Modules\DiagPatients\Support\BillPatients;
use App\Modules\DiagReferrers\Support\Referrers;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M77.02 Bills of a centre: the day, a new one, one with its money, what is owed, paper, settings. A patient is a name only for who may see names while the gate is open (BillPatients); else "bill 123". Written by hand (batch 45). */
class DiagBillController extends Controller
{
    use DiagBillPages;

    /** One day (?day=), or the bill with a number (?q=). */
    public function index(Request $request): View|RedirectResponse
    {
        $business = self::business();
        $asked = trim((string) BanglaInput::digits(is_string($request->query('q')) ? $request->query('q') : ''));

        if ($asked !== '' && ($found = preg_match('/^\d{1,9}$/', $asked) === 1 ? Bills::byNumber($business, (int) $asked) : null) !== null) {
            return redirect()->route('panel.diag_bills.show', $found);
        }

        $today = ChamberSettings::today();
        $day = min(self::dayAsked($request) ?? $today, $today);
        $at = CarbonImmutable::parse($day);
        $bills = Bills::query($business)->where('day', $day)->with('live')->orderByDesc('number')->get();

        return view('diag_bills::index', [
            'day' => $day, 'today' => $today, 'before' => $at->subDay()->toDateString(), 'after' => $day < $today ? $at->addDay()->toDateString() : null, 'bills' => $bills, 'missed' => $asked !== '', 'q' => $asked,
            'paid' => Bills::paidOf($bills->map(fn (DiagBill $b) => (string) $b->getKey())->all()), 'names' => BillPatients::namesOf($business, $bills->pluck('patient_id')), 'seesNames' => BillPatients::names($business), 'owed' => Bills::owedTotal($business),
            'listed' => Tests::query($business)->where('active', true)->exists(),
        ]);
    }

    /** Who owes: bills by day, the oldest first. */
    public function owed(): View
    {
        $business = self::business();
        $bills = Bills::withOwed($business)->orderBy('day')->orderBy('number')->paginate(DiagBillSettings::get('per_page'));

        return view('diag_bills::owed', ['bills' => $bills, 'paid' => Bills::paidOf(collect($bills->items())->map(fn (DiagBill $b) => (string) $b->getKey())->all()), 'names' => BillPatients::namesOf($business, collect($bills->items())->pluck('patient_id')), 'total' => Bills::owedTotal($business)]);
    }

    public function create(): View
    {
        $business = self::business();
        $accounts = MoneyAccounts::options();
        $manage = Access::allows('health.diagnostic.bill.manage');
        $prices = Tests::pricesOn($business, ChamberSettings::today());

        return view('diag_bills::create', [
            'business' => $business, 'groups' => Tests::of($business)->filter(fn ($t) => isset($prices[(string) $t->getKey()]))->groupBy('kind'), 'prices' => $prices, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => ChamberSettings::today(), 'key' => (string) Str::uuid(),
            'less' => $manage ? 100 : DiagBillSettings::lessPercent($business), 'manage' => $manage,
        ]);
    }

    public function store(DiagBillRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = self::business();
            $data = $request->values();
            // A name is put beside a bill only by who may see names.
            BillPatients::names($business) || $data['patient_id'] = null;
            $bill = Bills::write($business, $data, (string) $request->user()->getKey(), Access::allows('health.diagnostic.bill.manage'));
            $owed = Bills::owed($bill);

            return redirect()->route('panel.diag_bills.show', $bill)->with('success', __('diag_bills.done.'.($owed > 0 ? 'written_owed' : 'written'), ['bill' => $bill->label(), 'sum' => Money::show($owed)]));
        });
    }

    public function show(string $bill): View
    {
        $bill = self::own($bill);
        $accounts = MoneyAccounts::options();
        $sums = Bills::of($bill);
        $live = $bill->isOpen();
        $manage = Access::allows('health.diagnostic.bill.manage');

        return view('diag_bills::show', [
            'bill' => $bill, 'sums' => $sums, 'name' => BillPatients::name(self::business(), $bill->patient_id), 'doctor' => $bill->referrer_id === null ? null : (Referrers::options(self::business(), $bill->referrer_id)[$bill->referrer_id] ?? null), 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => ChamberSettings::today(), 'key' => (string) Str::uuid(),
            'manage' => $manage, 'record' => Access::allows('health.diagnostic.bill.record'), 'less' => $manage ? 100 : DiagBillSettings::lessPercent(self::business()), 'ready' => $live && $bill->lines->contains(fn ($l) => $l->ready_at !== null),
            'mayUndo' => $manage && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse()),
            'text' => (string) __('diag_bills.text.'.(! $live ? 'cancelled' : ($sums['owed'] > 0 ? 'owed' : 'paid')), ['business' => self::business()->name, 'bill' => $bill->label(), 'date' => Display::date($bill->day), 'sum' => Money::show($sums['net']), 'paid' => Money::show($sums['paid']), 'owed' => Money::show($sums['owed'])]),
        ]);
    }

    /** Two on a page: one for the patient, one that stays (Ordinance of 1982, section 6(2)); ?paper=thermal80 one small slip. */
    public function paper(Request $request, string $bill): View
    {
        $bill = self::own($bill);
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a4';
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);

        return view('diag_bills::print.receipt', ['layout' => $layout, 'title' => __('diag_bills.receipt.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $bill->number), 'docDate' => PrintLayout::date($layout, $bill->day), 'bill' => $bill, 'sums' => Bills::of($bill), 'paper' => $paper, 'name' => BillPatients::name(self::business(), $bill->patient_id)]);
    }

    public function settings(): View
    {
        return view('diag_bills::settings', ['set' => DiagBillSettings::of(self::business())]);
    }

    public function keep(DiagBillRequest $request): RedirectResponse
    {
        DiagBillSettings::save(self::business(), ['less_percent' => (int) ($request->validated('less_percent') ?? 0), 'owed' => $request->validated('owed')]);

        return redirect()->route('panel.diag_bills.settings')->with('success', __('diag_bills.done.settings'));
    }
}
