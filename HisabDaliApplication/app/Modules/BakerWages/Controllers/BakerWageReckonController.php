<?php

namespace App\Modules\BakerWages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BakerWages\Models\BakerWagePayment;
use App\Modules\BakerWages\Models\BakerWageRun;
use App\Modules\BakerWages\Requests\BakerWageRequest;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\BakerWages\Support\Pays;
use App\Modules\BakerWages\Support\Reckon;
use App\Modules\BakerWages\Support\Slip;
use App\Modules\BakerWages\Support\WageBook;
use App\Modules\BakerWages\Support\WageSettings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Labour\Support\WageBook as LabourBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M67.05 Reckon the batches of one maker or all up to a day, give the money or an advance, the slip, and taking either back. Added by hand (batch 40). */
class BakerWageReckonController extends Controller
{
    use WagePages;

    /** ?to=2026-12-24&person=… */
    public function create(Request $request): View
    {
        $business = self::business();
        $to = is_string($request->query('to')) && validator(['to' => $request->query('to')], ['to' => FieldRules::businessDate()])->passes() ? (string) $request->query('to') : WageBook::today();
        $one = Makers::find($business, self::asked($request, 'person'));
        $plan = Reckon::plan($business, $to, $one === null ? null : (string) $one->getKey());

        return view('baker_wages::reckon', ['plan' => $plan, 'to' => $to, 'one' => $one, 'formKey' => (string) Str::uuid(), 'people' => Makers::options($business), 'pages' => (int) WageSettings::get('batches_on_page')]);
    }

    public function store(BakerWageRequest $request): RedirectResponse
    {
        $to = (string) $request->validated('to');
        $one = self::asked($request, 'person');

        return $this->doing(function () use ($request, $to) {
            $runs = Reckon::save(self::business(), $to, $request->wages(), $request->key(), (string) $request->user()->getKey());
            $words = __('baker_wages.done.reckoned', ['n' => Display::number($runs->count()), 'sum' => Money::show((int) $runs->sum('total_paisa'))]);

            return $runs->count() === 1 ? redirect()->route('panel.baker_wages.run', $runs->first())->with('success', $words) : redirect()->route('panel.baker_wages.pay')->with('success', $words);
        }, route('panel.baker_wages.reckon', array_filter(['to' => $to, 'person' => $one])));
    }

    public function show(BakerWageRun $run): View
    {
        self::own($run);
        $run->load(['party', 'lines.item.baseUnit', 'voucher']);

        return view('baker_wages::run', ['run' => $run, 'rows' => Slip::rows($run), 'sums' => WageBook::around($run), 'owed' => WageBook::owedTo((string) $run->business_id, (string) $run->party_id), 'manage' => self::mayManage(), 'mayUndo' => self::mayUndo(), 'text' => Slip::text($run, (string) self::business()->name)]);
    }

    /** ?paper=a5|thermal80: maker, days, what he made by good, sum, given, left. */
    public function slip(Request $request, BakerWageRun $run): View
    {
        self::own($run);
        $run->load(['party', 'lines.item.baseUnit', 'voucher']);
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a5';
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);

        return view('baker_wages::slip', ['layout' => $layout, 'paper' => $paper, 'title' => __('baker_wages.slip.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $run->voucher?->number), 'docDate' => PrintLayout::date($layout, $run->to_on), 'run' => $run, 'rows' => Slip::rows($run, $layout['language']), 'sums' => WageBook::around($run)]);
    }

    public function undo(BakerWageRequest $request, BakerWageRun $run): RedirectResponse
    {
        self::own($run);

        return $this->doing(function () use ($request, $run) {
            VoucherAccess::assertMayTakeBack();
            Reckon::undo($run, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.baker_wages.run', $run)->with('success', __('baker_wages.done.run_undone'));
        });
    }

    /** Who is owed what; ?person=… for one of them, also ahead of his work. */
    public function pay(Request $request): View
    {
        $business = self::business();
        $one = Makers::find($business, self::asked($request, 'person'));
        $owed = WageBook::owed((string) $business->getKey(), $one === null ? null : [(string) $one->getKey()]);
        $people = $one !== null ? collect([$one]) : Makers::all($business)->filter(fn (Party $p) => ($owed[(string) $p->getKey()] ?? 0) > 0)->take((int) WageSettings::get('people_max'))->values();
        $accounts = MoneyAccounts::options();

        return view('baker_wages::pay', ['people' => $people, 'owed' => $owed, 'one' => $one, 'accounts' => $accounts, 'account' => LabourBook::defaultPaymentAccount($accounts), 'today' => WageBook::today(), 'formKey' => (string) Str::uuid(), 'names' => Makers::options($business)]);
    }

    public function give(BakerWageRequest $request): RedirectResponse
    {
        $one = self::asked($request, 'person');

        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $paid = Pays::pay(self::business(), $request->sums(), ['account_id' => (string) $v['account_id'], 'day' => $v['day'], 'key' => $request->key(), 'ahead' => $request->boolean('ahead'), 'note' => $v['note'] ?? null], (string) $request->user()->getKey());
            $words = __('baker_wages.done.paid', ['n' => Display::number($paid->count()), 'sum' => Money::show((int) $paid->sum('amount_paisa'))]);

            return ($paid->count() === 1 ? redirect()->route('panel.baker_wages.person', $paid->first()->party_id) : redirect()->route('panel.baker_wages.index'))->with('success', $words);
        }, route('panel.baker_wages.pay', array_filter(['person' => $one])));
    }

    public function undoPayment(BakerWageRequest $request, BakerWagePayment $payment): RedirectResponse
    {
        self::own($payment);

        return $this->doing(function () use ($request, $payment) {
            VoucherAccess::assertMayTakeBack();
            Pays::undo($payment, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.baker_wages.person', $payment->party_id)->with('success', __('baker_wages.done.payment_undone'));
        });
    }

    private static function asked(Request $request, string $key): ?string
    {
        return is_string($request->query($key)) && Str::isUuid($request->query($key)) ? (string) $request->query($key) : null;
    }
}
