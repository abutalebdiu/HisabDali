<?php

namespace App\Modules\FreeMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Models\FreeWalletMove;
use App\Modules\FreeMoney\Models\FreeWithdrawal;
use App\Modules\FreeMoney\Requests\MoveRequest;
use App\Modules\FreeMoney\Requests\StepRequest;
use App\Modules\FreeMoney\Requests\WalletRequest;
use App\Modules\FreeMoney\Support\Fees;
use App\Modules\FreeMoney\Support\Rates;
use App\Modules\FreeMoney\Support\WalletBook;
use App\Modules\FreeMoney\Support\Wallets;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M47.03 The wallets of a freelancer, what is written in them, and the page of fees. Added by hand (batch 29). */
class FreeWalletController extends Controller
{
    use ForWallets;

    public function index(): View
    {
        $id = (string) self::business()->getKey();

        return view('free_money::index', ['wallets' => FreeWallet::query()->orderByDesc('active')->orderBy('name')->orderBy('currency')->get(), 'balances' => Wallets::balances($id), 'onWay' => Wallets::onWay($id),
            'way' => FreeWithdrawal::query()->where('state', FreeWithdrawal::WAY)->with(['wallet', 'toWallet', 'account'])->orderBy('left_on')->get(),
            'missing' => FreeWithdrawal::query()->where('state', FreeWithdrawal::ARRIVED)->whereNotNull('account_id')->whereNull('paper_on')->whereHas('wallet', fn ($q) => $q->where('currency', '<>', Fx::TAKA))->count(), 'today' => FreeSettings::today()]);
    }

    public function show(FreeWallet $wallet): View
    {
        return view('free_money::show', ['wallet' => $wallet, 'balance' => Wallets::balance($wallet), 'onWay' => Wallets::onWay((string) $wallet->business_id)[(string) $wallet->getKey()] ?? 0,
            'moves' => $wallet->moves()->with(['voucher', 'project'])->orderByDesc('on_day')->orderByDesc('created_at')->paginate(30), 'hasOpening' => $wallet->moves()->standing()->where('kind', 'opening')->exists()]);
    }

    public function create(): View
    {
        return view('free_money::form', ['wallet' => null, 'names' => WalletBook::names(), 'currencies' => Fx::options(), 'today' => FreeSettings::today(), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function store(WalletRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $wallet = WalletBook::open(self::business(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.free_wallets.show', $wallet)->with('success', __('free_money.done.opened'));
        }, ['rate' => 'opening_rate', 'minor' => 'opening', 'amount' => 'opening', 'voucher_date' => 'opening_day']);
    }

    public function edit(FreeWallet $wallet): View
    {
        return view('free_money::form', ['wallet' => $wallet, 'names' => WalletBook::names(), 'currencies' => Fx::options(), 'today' => FreeSettings::today(), 'key' => null]);
    }

    public function update(WalletRequest $request, FreeWallet $wallet): RedirectResponse
    {
        return $this->trying(function () use ($request, $wallet) {
            WalletBook::change($wallet, $request->details());

            return redirect()->route('panel.free_wallets.show', $wallet)->with('success', __('free_money.done.changed'));
        });
    }

    public function state(Request $request, FreeWallet $wallet): RedirectResponse
    {
        return $this->trying(function () use ($request, $wallet) {
            $row = WalletBook::setActive($wallet, $request->boolean('active'));

            return redirect()->route('panel.free_wallets.show', $wallet)->with('success', __('free_money.done.'.($row->active ? 'reopened' : 'closed')));
        });
    }

    /** The form of a fee, something bought, a count, or the opening. */
    public function write(FreeWallet $wallet, string $kind): View
    {
        $business = self::business();
        $kind === 'bought' && SystemAccounts::ensure($business, WalletBook::TOOLS);

        return view('free_money::write', ['wallet' => $wallet, 'kind' => $kind, 'balance' => Wallets::balance($wallet), 'onWay' => Wallets::onWay((string) $business->getKey())[(string) $wallet->getKey()] ?? 0, 'today' => FreeSettings::today(), 'key' => (string) old('form_key', Str::uuid()),
            'last' => in_array($kind, ['correction', 'opening'], true) && $wallet->currency !== Fx::TAKA ? Rates::last($business, $wallet->currency) : null,
            'projects' => in_array($kind, ['fee', 'bought'], true) ? Projects::options($business) : [], 'headings' => $kind === 'bought' ? SalesBook::chargeAccounts($business) : [], 'tools' => $kind === 'bought' ? SalesBook::accountId((string) $business->getKey(), WalletBook::TOOLS) : null]);
    }

    public function book(MoveRequest $request, FreeWallet $wallet, string $kind): RedirectResponse
    {
        return $this->trying(function () use ($request, $wallet, $kind) {
            $data = $request->details();
            // A project the member may not see is no choice of his.
            blank($data['project_id'] ?? null) || Projects::seen(self::business())->whereKey($data['project_id'])->exists() || Wallets::refuse('project', [], 'project_id');
            $user = (string) $request->user()->getKey();
            $voucher = match ($kind) {
                'fee' => WalletBook::fee($wallet, $data, $user), 'bought' => WalletBook::buy($wallet, $data, $user), 'opening' => WalletBook::opening($wallet, $data, $user), default => WalletBook::count($wallet, $data, $user)
            };

            return redirect()->route('panel.free_wallets.show', $wallet)->with('success', __('free_money.done.'.($voucher === null ? 'agrees' : 'written')));
        }, ['minor' => 'amount', 'voucher_date' => 'day']);
    }

    /** A fee, a thing bought, a count or an opening written by mistake; a withdrawal too. What a client paid is taken back on its own page. */
    public function reverse(StepRequest $request, FreeWalletMove $move): RedirectResponse
    {
        return $this->trying(function () use ($request, $move) {
            self::takeBack($move->voucher, (string) $request->validated('why'), (string) $request->user()->getKey());

            return redirect()->route('panel.free_wallets.show', $move->wallet_id)->with('success', __('free_money.done.reversed'));
        }, ['reason' => 'why']);
    }

    public function fees(Request $request): View|Response
    {
        $period = ReportPeriod::fromRequest($request, 'this_fy');
        $by = in_array($request->query('by'), Fees::BY, true) ? (string) $request->query('by') : Fees::BY[0];
        $table = Fees::table(self::business(), $period->from->toDateString(), $period->to->toDateString(), $by);
        $sheet = Fees::sheet($table, $by);

        return Fees::export($request, $sheet, $period) ?? view('free_money::fees', ['entry' => ReportRegistry::find(Fees::REPORT), 'period' => $period, 'by' => $by, 'total' => $table['total']] + $sheet);
    }
}
