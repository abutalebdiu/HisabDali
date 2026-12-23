<?php

namespace App\Modules\FreeMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeMoney\Models\FreeWallet;
use App\Modules\FreeMoney\Models\FreeWithdrawal;
use App\Modules\FreeMoney\Requests\StepRequest;
use App\Modules\FreeMoney\Requests\WithdrawRequest;
use App\Modules\FreeMoney\Support\Rates;
use App\Modules\FreeMoney\Support\Wallets;
use App\Modules\FreeMoney\Support\Withdrawals;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M47.03 Money taken out of a wallet: sent, arrived, its papers. Added by hand (batch 29). */
class FreeWithdrawalController extends Controller
{
    use ForWallets;

    public function index(Request $request): View
    {
        $missing = $request->boolean('missing');

        return view('free_money::withdrawals.index', ['missing' => $missing, 'rows' => FreeWithdrawal::query()->with(['wallet', 'toWallet', 'account', 'voucher'])
            ->when($missing, fn ($q) => $q->where('state', FreeWithdrawal::ARRIVED)->whereNotNull('account_id')->whereNull('paper_on')->whereHas('wallet', fn ($q) => $q->where('currency', '<>', Fx::TAKA)))
            ->orderByRaw("case state when 'way' then 0 else 1 end")->orderByRaw('coalesce(came_on, left_on) desc')->orderByDesc('created_at')->paginate(30)->withQueryString()]);
    }

    public function show(FreeWithdrawal $withdrawal): View
    {
        $withdrawal->load(['wallet', 'toWallet', 'account', 'voucher', 'creator:id,name']);

        return view('free_money::withdrawals.show', ['row' => $withdrawal, 'foreign' => $withdrawal->wallet->currency !== Fx::TAKA, 'today' => FreeSettings::today(), 'last' => $withdrawal->state === FreeWithdrawal::WAY ? Rates::last(self::business(), $withdrawal->wallet->currency) : null]);
    }

    public function create(FreeWallet $wallet): View|RedirectResponse
    {
        $business = self::business();
        $today = FreeSettings::today();
        $to = collect(SalesBook::paymentAccounts($business))->mapWithKeys(fn (string $name, string $id) => ['account:'.$id => $name])
            ->union(collect(Wallets::options($business, $wallet->currency))->except((string) $wallet->getKey())->mapWithKeys(fn (string $name, string $id) => ['wallet:'.$id => __('free_money.withdraw.to_wallet', ['wallet' => $name])]))->all();

        return view('free_money::withdrawals.create', ['wallet' => $wallet, 'to' => $to, 'free' => Wallets::available($wallet, $today), 'balance' => Wallets::balance($wallet), 'today' => $today, 'key' => (string) old('form_key', Str::uuid()), 'foreign' => $wallet->currency !== Fx::TAKA,
            'chosen' => FreeWithdrawal::query()->where('wallet_id', $wallet->getKey())->whereNotNull('account_id')->latest()->value('account_id')]);
    }

    public function store(WithdrawRequest $request, FreeWallet $wallet): RedirectResponse
    {
        return $this->trying(function () use ($request, $wallet) {
            $row = Withdrawals::send($wallet, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.free_wallets.withdrawals.show', $row)->with('success', __('free_money.done.'.($row->state === FreeWithdrawal::ARRIVED ? 'arrived' : 'sent')));
        }, ['voucher_date' => 'came_on', 'day' => 'left_on']);
    }

    public function arrive(WithdrawRequest $request, FreeWithdrawal $withdrawal): RedirectResponse
    {
        return $this->trying(function () use ($request, $withdrawal) {
            Withdrawals::arrive($withdrawal, $request->arrival($withdrawal->to_wallet_id !== null), (string) $request->user()->getKey());

            return redirect()->route('panel.free_wallets.withdrawals.show', $withdrawal)->with('success', __('free_money.done.arrived'));
        }, ['voucher_date' => 'came_on', 'day' => 'came_on', 'amount' => 'form']);
    }

    public function papers(StepRequest $request, FreeWithdrawal $withdrawal): RedirectResponse
    {
        return $this->trying(function () use ($request, $withdrawal) {
            Withdrawals::papers($withdrawal, $request->papers());

            return back()->with('success', __('free_money.done.papers'));
        });
    }

    public function cancel(StepRequest $request, FreeWithdrawal $withdrawal): RedirectResponse
    {
        return $this->trying(function () use ($request, $withdrawal) {
            $why = (string) $request->validated('why');
            // What arrived is taken back with its voucher; what is on the way only stops.
            $withdrawal->state === FreeWithdrawal::ARRIVED ? self::takeBack($withdrawal->voucher, $why, (string) $request->user()->getKey()) : Withdrawals::cancel($withdrawal, $why);

            return redirect()->route('panel.free_wallets.withdrawals.show', $withdrawal)->with('success', __('free_money.done.reversed'));
        }, ['reason' => 'why']);
    }
}
