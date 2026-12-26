<?php

namespace App\Modules\TailorWages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Labour\Support\WageBook as LabourBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorWages\Models\TailorWagePayment;
use App\Modules\TailorWages\Models\TailorWageRun;
use App\Modules\TailorWages\Requests\TailorWageRequest;
use App\Modules\TailorWages\Support\Pays;
use App\Modules\TailorWages\Support\Reckon;
use App\Modules\TailorWages\Support\Slip;
use App\Modules\TailorWages\Support\WageBook;
use App\Modules\TailorWages\Support\WagePeople;
use App\Modules\TailorWages\Support\WageSettings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M62.04 Reckon the pieces of one tailor or all up to a day, give the money or an advance, the slip, and taking either back. Added by hand (batch 38). */
class TailorWageReckonController extends Controller
{
    use WagePages;

    /** ?to=2026-12-24&person=… */
    public function create(Request $request): View
    {
        $business = self::business();
        $to = is_string($request->query('to')) && validator(['to' => $request->query('to')], ['to' => FieldRules::businessDate()])->passes() ? (string) $request->query('to') : WageBook::today();
        $one = WagePeople::find($business, self::asked($request, 'person'));
        $plan = Reckon::plan($business, $to, $one === null ? null : (string) $one->getKey());

        return view('tailor_wages::reckon', ['plan' => $plan, 'to' => $to, 'one' => $one, 'formKey' => (string) Str::uuid(), 'people' => WagePeople::options($business), 'pages' => (int) WageSettings::get('pieces_on_page'),
            'garments' => TailorGarment::query()->get()->mapWithKeys(fn (TailorGarment $g) => [(string) $g->getKey() => $g->label()])->all()]);
    }

    public function store(TailorWageRequest $request): RedirectResponse
    {
        $to = (string) $request->validated('to');
        $one = self::asked($request, 'person');

        return $this->doing(function () use ($request, $to) {
            $runs = Reckon::save(self::business(), $to, $request->wages(), $request->key(), (string) $request->user()->getKey());
            $words = __('tailor_wages.done.reckoned', ['n' => Display::number($runs->count()), 'sum' => Money::show((int) $runs->sum('total_paisa'))]);

            return $runs->count() === 1 ? redirect()->route('panel.tailor_wages.run', $runs->first())->with('success', $words) : redirect()->route('panel.tailor_wages.pay')->with('success', $words);
        }, route('panel.tailor_wages.reckon', array_filter(['to' => $to, 'person' => $one])));
    }

    public function show(TailorWageRun $run): View
    {
        self::own($run);
        $run->load(['party', 'lines.garment', 'voucher']);

        return view('tailor_wages::run', ['run' => $run, 'rows' => Slip::rows($run), 'sums' => WageBook::around($run), 'owed' => WageBook::owedTo((string) $run->business_id, (string) $run->party_id), 'manage' => self::mayManage(), 'mayUndo' => self::mayUndo(), 'text' => Slip::text($run, (string) self::business()->name)]);
    }

    /** ?paper=a5|thermal80: tailor, days, pieces by garment, sum, given, left; no customer. */
    public function slip(Request $request, TailorWageRun $run): View
    {
        self::own($run);
        $run->load(['party', 'lines.garment', 'voucher']);
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a5';
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);

        return view('tailor_wages::slip', ['layout' => $layout, 'paper' => $paper, 'title' => __('tailor_wages.slip.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $run->voucher?->number), 'docDate' => PrintLayout::date($layout, $run->to_on), 'run' => $run, 'rows' => Slip::rows($run, $layout['language']), 'sums' => WageBook::around($run)]);
    }

    public function undo(TailorWageRequest $request, TailorWageRun $run): RedirectResponse
    {
        self::own($run);

        return $this->doing(function () use ($request, $run) {
            VoucherAccess::assertMayTakeBack();
            Reckon::undo($run, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.tailor_wages.run', $run)->with('success', __('tailor_wages.done.run_undone'));
        });
    }

    /** Who is owed what; ?person=… for one of them, also ahead of his work. */
    public function pay(Request $request): View
    {
        $business = self::business();
        $one = WagePeople::find($business, self::asked($request, 'person'));
        $owed = WageBook::owed((string) $business->getKey(), $one === null ? null : [(string) $one->getKey()]);
        $people = $one !== null ? collect([$one]) : WagePeople::all($business)->filter(fn (Party $p) => ($owed[(string) $p->getKey()] ?? 0) > 0)->take((int) WageSettings::get('people_max'))->values();
        $accounts = MoneyAccounts::options();

        return view('tailor_wages::pay', ['people' => $people, 'owed' => $owed, 'one' => $one, 'accounts' => $accounts, 'account' => LabourBook::defaultPaymentAccount($accounts), 'today' => WageBook::today(), 'formKey' => (string) Str::uuid(), 'names' => WagePeople::options($business)]);
    }

    public function give(TailorWageRequest $request): RedirectResponse
    {
        $one = self::asked($request, 'person');

        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $paid = Pays::pay(self::business(), $request->sums(), ['account_id' => (string) $v['account_id'], 'day' => $v['day'], 'key' => $request->key(), 'ahead' => $request->boolean('ahead'), 'note' => $v['note'] ?? null], (string) $request->user()->getKey());
            $words = __('tailor_wages.done.paid', ['n' => Display::number($paid->count()), 'sum' => Money::show((int) $paid->sum('amount_paisa'))]);

            return ($paid->count() === 1 ? redirect()->route('panel.tailor_wages.person', $paid->first()->party_id) : redirect()->route('panel.tailor_wages.index'))->with('success', $words);
        }, route('panel.tailor_wages.pay', array_filter(['person' => $one])));
    }

    public function undoPayment(TailorWageRequest $request, TailorWagePayment $payment): RedirectResponse
    {
        self::own($payment);

        return $this->doing(function () use ($request, $payment) {
            VoucherAccess::assertMayTakeBack();
            Pays::undo($payment, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.tailor_wages.person', $payment->party_id)->with('success', __('tailor_wages.done.payment_undone'));
        });
    }

    private static function asked(Request $request, string $key): ?string
    {
        return is_string($request->query($key)) && Str::isUuid($request->query($key)) ? (string) $request->query($key) : null;
    }
}
