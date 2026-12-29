<?php

namespace App\Modules\WorkWages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Labour\Support\WageBook as LabourBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\WorkWages\Models\WorkWagePayment;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Modules\WorkWages\Requests\WorkWageRequest;
use App\Modules\WorkWages\Support\Pays;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\Slip;
use App\Modules\WorkWages\Support\WageBook;
use App\Modules\WorkWages\Support\WageSettings;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M70.03, M71.03, M72.03 Reckon the work of one person or all up to a day, give the money or an advance, the slip, and taking either back. Added by hand (batch 42). */
class WorkWageReckonController extends Controller
{
    use WagePages;

    /** ?to=2027-01-24&person=… */
    public function create(Request $request): View
    {
        [$business, $trade] = [self::business(), self::trade()];
        $to = is_string($request->query('to')) && validator(['to' => $request->query('to')], ['to' => FieldRules::businessDate()])->passes() ? (string) $request->query('to') : WageBook::today();
        $one = People::known($business, $trade, self::asked($request, 'person'));

        return self::page('reckon', ['plan' => Reckon::plan($business, $trade, $to, $one === null ? null : (string) $one->getKey()), 'to' => $to, 'one' => $one, 'formKey' => (string) Str::uuid(), 'most' => (int) WageSettings::get('entries_on_page')]);
    }

    public function store(WorkWageRequest $request): RedirectResponse
    {
        $to = (string) $request->validated('to');

        return $this->doing(function () use ($request, $to) {
            $runs = Reckon::save(self::business(), self::trade(), $to, $request->wages(), $request->key(), (string) $request->user()->getKey());
            $words = __('work_wages.done.reckoned', ['n' => Display::number($runs->count()), 'sum' => Money::show((int) $runs->sum('total_paisa'))]);

            return redirect()->to($runs->count() === 1 ? self::to('run', $runs->first()) : self::to('pay'))->with('success', $words);
        }, self::to('reckon', array_filter(['to' => $to, 'person' => self::asked($request, 'person')])));
    }

    public function show(WorkWageRun $run): View
    {
        self::own($run);
        $run->load(['party', 'lines.item.baseUnit', 'voucher']);

        return self::page('run', ['run' => $run, 'rows' => Slip::rows($run), 'sums' => WageBook::around($run), 'owed' => WageBook::owedTo((string) $run->business_id, $run->trade, (string) $run->party_id), 'mayUndo' => self::mayUndo(), 'text' => Slip::text($run, (string) self::business()->name)]);
    }

    /** ?paper=a5|thermal80 */
    public function slip(Request $request, WorkWageRun $run): View
    {
        self::own($run);
        $run->load(['party', 'lines.item.baseUnit', 'voucher']);
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a5';
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);

        return self::page('slip', ['layout' => $layout, 'paper' => $paper, 'title' => __('work_wages.slip.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $run->voucher?->number), 'docDate' => PrintLayout::date($layout, $run->to_on), 'run' => $run, 'rows' => Slip::rows($run, $layout['language']), 'sums' => WageBook::around($run)]);
    }

    public function undo(WorkWageRequest $request, WorkWageRun $run): RedirectResponse
    {
        self::own($run);

        return $this->doing(function () use ($request, $run) {
            VoucherAccess::assertMayTakeBack();
            Reckon::undo($run, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to(self::to('run', $run))->with('success', __('work_wages.done.run_undone'));
        });
    }

    /** Who is owed what; ?person=… for one of them, also ahead of the work. */
    public function pay(Request $request): View
    {
        [$business, $trade] = [self::business(), self::trade()];
        $one = People::known($business, $trade, self::asked($request, 'person'));
        $owed = WageBook::owed((string) $business->getKey(), $trade, $one === null ? null : [(string) $one->getKey()]);
        $people = $one !== null ? collect([$one]) : People::everybody($business, $trade)->filter(fn (Party $p) => ($owed[(string) $p->getKey()] ?? 0) > 0)->take((int) WageSettings::get('people_max'))->values();
        $accounts = MoneyAccounts::options();

        return self::page('pay', ['people' => $people, 'owed' => $owed, 'one' => $one, 'accounts' => $accounts, 'account' => LabourBook::defaultPaymentAccount($accounts), 'today' => WageBook::today(), 'formKey' => (string) Str::uuid(), 'names' => People::all($business, $trade)]);
    }

    public function give(WorkWageRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $paid = Pays::pay(self::business(), self::trade(), $request->sums(), ['account_id' => (string) $v['account_id'], 'day' => $v['day'], 'key' => $request->key(), 'ahead' => $request->boolean('ahead'), 'note' => $v['note'] ?? null], (string) $request->user()->getKey());
            $words = __('work_wages.done.paid', ['n' => Display::number($paid->count()), 'sum' => Money::show((int) $paid->sum('amount_paisa'))]);

            return redirect()->to($paid->count() === 1 ? self::to('person', $paid->first()->party_id) : self::to('index'))->with('success', $words);
        }, self::to('pay', array_filter(['person' => self::asked($request, 'person')])));
    }

    public function undoPayment(WorkWageRequest $request, WorkWagePayment $payment): RedirectResponse
    {
        self::own($payment);

        return $this->doing(function () use ($request, $payment) {
            VoucherAccess::assertMayTakeBack();
            Pays::undo($payment, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to(self::to('person', $payment->party_id))->with('success', __('work_wages.done.payment_undone'));
        });
    }
}
