<?php

namespace App\Modules\MosquePay\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosquePay\Models\MosquePayment;
use App\Modules\MosquePay\Models\MosquePayRun;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Requests\PayRequest;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\MosquePay\Support\PayHouses;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\PaySettings;
use App\Modules\MosquePay\Support\Slip;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M48.03 Money given to the imam, muazzin and khadem, to one or to all at once, with a slip for each. Added by hand (batch 30). */
class PayMoneyController extends Controller
{
    use PayPages;

    /** Times of paying, newest first. */
    public function index(): View
    {
        return view('mosque_pay::payments', ['runs' => MosquePayRun::query()->with(['account', 'fund', 'payments.staff.party', 'payments.voucher'])->orderByDesc('paid_on')->orderByDesc('created_at')->paginate((int) PaySettings::get('per_page'))]);
    }

    /** Who is owed what; ?person=… for one of them. */
    public function create(Request $request): View
    {
        $business = self::business();
        $id = (string) $business->getKey();
        $one = is_string($request->query('person')) && Str::isUuid($request->query('person')) ? $request->query('person') : null;
        $people = MosquePay::staff($id)->with('party')->when($one !== null, fn ($q) => $q->whereKey($one))->get()->sortBy(fn (MosqueStaff $s) => [PayHouses::place($s->post), $s->name()])->values();
        $owed = array_filter(array_map(fn (array $b) => $b['owed'], MosquePay::balances($id, $people)), fn (int $v) => $v > 0);
        $people = $people->filter(fn (MosqueStaff $s) => isset($owed[(string) $s->getKey()]))->take((int) PaySettings::get('pay_max'))->values();
        $accounts = MoneyAccounts::options();

        return view('mosque_pay::pay', ['people' => $people, 'owed' => $owed, 'one' => $one, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'zakat' => PayHouses::funds($business) && Funds::active($business)->contains('kind', Fund::ZAKAT), 'own' => MosquePay::own($business),
            'today' => MosquePay::today(), 'formKey' => (string) Str::uuid(), 'loans' => Access::allows('core.ledger.loan.create') && Route::has('panel.loans.create') ? route('panel.loans.create') : null]);
    }

    public function store(PayRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $run = Pays::pay(self::business(), $request->sums(), ['account_id' => (string) $v['account_id'], 'day' => $v['day'], 'key' => $request->key(), 'fund_id' => PayHouses::funds(self::business()) ? $v['fund_id'] ?? null : null, 'zakat_yes' => $request->boolean('zakat_yes'), 'reference' => $v['reference'] ?? null, 'note' => $v['note'] ?? null], (string) $request->user()->getKey());
            $paid = $run->payments()->get();

            return redirect()->to(PayHouses::route('payment', $run))->with('success', PayHouses::say('done.paid', ['count' => Display::number($paid->count()), 'sum' => Money::show((int) $paid->sum('amount_paisa'))]));
        }, PayHouses::route('pay', array_filter(['person' => $request->query('person')])));
    }

    public function show(MosquePayRun $run): View
    {
        $run->load(['account', 'fund', 'payments.staff.party', 'payments.voucher']);

        return view('mosque_pay::payment', ['run' => $run, 'payments' => $run->payments->sortBy(fn (MosquePayment $p) => $p->staff?->name())->values(), 'mayUndo' => self::mayUndo()]);
    }

    /** The paper of one payment, to print or to copy as text. */
    public function slip(MosquePayment $payment): View
    {
        $payment->load(['run.account', 'run.fund', 'staff.party', 'voucher']);
        $layout = PrintLayout::for(self::business(), 'receipt', null, 'a5');

        return view('mosque_pay::print.slip', ['layout' => $layout, 'title' => PayHouses::say('slip.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $payment->voucher->number), 'docDate' => PrintLayout::date($layout, $payment->run->paid_on),
            'payment' => $payment, 'text' => Slip::text($payment, self::business())]);
    }

    public function undo(PayRequest $request, MosquePayment $payment): RedirectResponse
    {
        return $this->takeBack($request, (string) $payment->run_id, fn (string $why, string $by) => Pays::undo($payment, $why, $by));
    }

    public function undoAll(PayRequest $request, MosquePayRun $run): RedirectResponse
    {
        return $this->takeBack($request, (string) $run->getKey(), fn (string $why, string $by) => Pays::undoAll($run, $why, $by));
    }

    /** @param \Closure(string, string): mixed $do */
    private function takeBack(PayRequest $request, string $runId, \Closure $do): RedirectResponse
    {
        $back = PayHouses::route('payment', $runId);

        return $this->doing(function () use ($request, $do, $back) {
            VoucherAccess::assertMayTakeBack();
            $do((string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', PayHouses::say('done.payment_undone'));
        }, $back);
    }
}
