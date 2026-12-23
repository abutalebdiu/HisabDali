<?php

namespace App\Modules\FreeTeam\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FreeTeam\Models\FreeTeamPayment;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Models\FreeTeamRun;
use App\Modules\FreeTeam\Requests\TeamRequest;
use App\Modules\FreeTeam\Support\Pays;
use App\Modules\FreeTeam\Support\People;
use App\Modules\FreeTeam\Support\Slip;
use App\Modules\FreeTeam\Support\Team;
use App\Modules\FreeTeam\Support\TeamSettings;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M47.04 Money given to the team, to one or to many at once, with a slip for each. Added by hand (batch 29). */
class TeamPayController extends Controller
{
    use TeamPages;

    /** Times of paying, newest first. */
    public function index(): View
    {
        return view('free_team::payments', ['runs' => FreeTeamRun::query()->with(['account', 'payments.person.party', 'payments.voucher'])->orderByDesc('paid_on')->orderByDesc('created_at')->paginate((int) TeamSettings::get('per_page'))]);
    }

    /** Who is owed what; ?person=… for one of them. */
    public function create(Request $request): View
    {
        $business = self::business();
        $one = is_string($request->query('person')) && Str::isUuid($request->query('person')) ? $request->query('person') : null;
        $people = FreeTeamPerson::query()->with('party')->when($one !== null, fn ($q) => $q->whereKey($one))->get()->sortBy(fn (FreeTeamPerson $p) => $p->name())->values();
        $owed = array_filter(array_map(fn (array $b) => $b['owed'], Team::balances((string) $business->getKey(), $people)), fn (int $v) => $v > 0);
        $people = $people->filter(fn (FreeTeamPerson $p) => isset($owed[(string) $p->getKey()]))->take((int) TeamSettings::get('pay_max'))->values();
        $accounts = MoneyAccounts::options();

        return view('free_team::pay', ['people' => $people, 'owed' => $owed, 'one' => $one, 'employees' => People::employees($business, $people->pluck('party_id')->map(strval(...))->all()), 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts),
            'today' => Carbon::now('Asia/Dhaka')->toDateString(), 'formKey' => (string) Str::uuid(), 'loans' => Access::allows('core.ledger.loan.create') && Route::has('panel.loans.create') ? route('panel.loans.create') : null]);
    }

    public function store(TeamRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $run = Pays::pay(self::business(), $request->sums(), ['account_id' => (string) $v['account_id'], 'day' => $v['day'], 'key' => $request->key(), 'reference' => $v['reference'] ?? null, 'note' => $v['note'] ?? null], (string) $request->user()->getKey());
            $paid = $run->payments()->get();

            // Who may pay but not see the pages of the team stays on the form.
            return redirect()->to(Access::allows('service.freelance.team.view') ? route('panel.free_team.payment', $run) : route('panel.free_team.pay'))->with('success', __('free_team.done.paid', ['count' => Display::number($paid->count()), 'sum' => Money::show((int) $paid->sum('amount_paisa'))]));
        }, route('panel.free_team.pay'));
    }

    public function show(FreeTeamRun $run): View
    {
        $run->load(['account', 'payments.person.party', 'payments.voucher']);

        return view('free_team::payment', ['run' => $run, 'payments' => $run->payments->sortBy(fn (FreeTeamPayment $p) => $p->person?->name())->values(), 'mayUndo' => self::mayUndo()]);
    }

    /** The paper of one payment, to print or to copy as text. */
    public function slip(FreeTeamPayment $payment): View
    {
        $payment->load(['run.account', 'person.party', 'voucher']);
        $layout = PrintLayout::for(self::business(), 'receipt', null, 'a5');

        return view('free_team::print.slip', ['layout' => $layout, 'title' => __('free_team.slip.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $payment->voucher->number), 'docDate' => PrintLayout::date($layout, $payment->run->paid_on),
            'payment' => $payment, 'text' => Slip::text($payment, self::business())]);
    }

    public function undo(TeamRequest $request, FreeTeamPayment $payment): RedirectResponse
    {
        $back = route('panel.free_team.payment', $payment->run_id);

        return $this->doing(function () use ($request, $payment, $back) {
            VoucherAccess::assertMayTakeBack();
            Pays::undo($payment, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', __('free_team.done.payment_undone'));
        }, $back);
    }

    public function undoAll(TeamRequest $request, FreeTeamRun $run): RedirectResponse
    {
        $back = route('panel.free_team.payment', $run);

        return $this->doing(function () use ($request, $run, $back) {
            VoucherAccess::assertMayTakeBack();
            Pays::undoAll($run, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', __('free_team.done.payment_undone'));
        }, $back);
    }
}
