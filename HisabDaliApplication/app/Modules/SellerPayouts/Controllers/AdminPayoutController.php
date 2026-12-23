<?php

namespace App\Modules\SellerPayouts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\SellerPayouts\Models\SellerPayout;
use App\Modules\SellerPayouts\Models\SellerPayoutAccount;
use App\Modules\SellerPayouts\Requests\PayoutNoteRequest;
use App\Modules\SellerPayouts\Requests\PayoutSentRequest;
use App\Modules\SellerPayouts\Requests\PayoutSettingsRequest;
use App\Modules\SellerPayouts\Support\PayoutAccounts;
use App\Modules\SellerPayouts\Support\PayoutException;
use App\Modules\SellerPayouts\Support\PayoutFiles;
use App\Modules\SellerPayouts\Support\Payouts;
use App\Modules\SellerPayouts\Support\PayoutSettings;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M18.08, M18.11 Payouts to sellers (/admin/seller_payouts): drafts, agreeing, sending, the accounts and the settings. Added by hand (batch 16). */
class AdminPayoutController extends Controller
{
    public function index(Request $request): View
    {
        $counts = SellerPayout::query()->toBase()->selectRaw('state, count(*) as n, coalesce(sum(net_paisa), 0) as paisa')->groupBy('state')->get()->keyBy('state');
        $state = $request->query('show');
        $state = is_string($state) && in_array($state, SellerPayout::STATES, true) ? $state : (isset($counts[SellerPayout::DRAFT]) ? SellerPayout::DRAFT : (isset($counts[SellerPayout::APPROVED]) ? SellerPayout::APPROVED : SellerPayout::SENT));
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 60) : '';
        $ready = Payouts::ready();

        return view('seller_payouts::admin.index', [
            'payouts' => SellerPayout::query()->where('state', $state)->search($search)->with(['business', 'account'])->orderByDesc('created_at')->orderByDesc('number')->paginate((int) PayoutSettings::get('per_page'))->withQueryString(),
            'counts' => $counts, 'state' => $state, 'search' => $search,
            'ready' => $ready, 'sellers' => Business::query()->whereKey($ready->pluck('business_id')->unique())->pluck('name', 'id'),
            'accounts' => SellerPayoutAccount::query()->whereIn('business_id', $ready->pluck('business_id')->unique())->where('state', SellerPayoutAccount::APPROVED)->get()->keyBy('business_id'),
        ]);
    }

    public function make(Request $request): RedirectResponse
    {
        $done = Payouts::make($request->user('admin')?->getKey());

        return redirect()->route('admin.seller_payouts.index', ['show' => 'draft'])->with($done['made'] > 0 ? 'success' : 'info', __('seller_payout.done.made', array_map(Display::number(...), $done)));
    }

    public function show(string $number): View
    {
        $payout = $this->find($number)->load(['business', 'account', 'approver', 'sender', 'holds.order', 'holds.bill.booking', 'holds.payment']);

        return view('seller_payouts::admin.show', ['payout' => $payout, 'other' => ! PayoutSettings::get('two_people') || (string) $payout->approved_by !== (string) auth('admin')->id()]);
    }

    public function approve(Request $request, string $number): RedirectResponse
    {
        return $this->act($number, 'approved', fn (SellerPayout $p) => Payouts::approve($p, $request->user('admin')?->getKey()));
    }

    public function sent(PayoutSentRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'sent', fn (SellerPayout $p) => Payouts::sent($p, $request->validated('reference'), (string) $request->validated('sent_on'), $request->user('admin')?->getKey()));
    }

    public function cancel(PayoutNoteRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'cancelled', fn (SellerPayout $p) => Payouts::cancel($p, (string) $request->validated('note'), $request->user('admin')?->getKey()));
    }

    /** For the provider: every order of a payout with its transaction ID. */
    public function file(string $number): StreamedResponse
    {
        return PayoutFiles::orders($this->find($number));
    }

    /** For the bank: one line for each payout agreed to and not sent yet. */
    public function files(): StreamedResponse
    {
        return PayoutFiles::approved();
    }

    // ------------------------------------------------- accounts, settings

    public function accounts(Request $request): View
    {
        $state = $request->query('show');
        $state = is_string($state) && in_array($state, ['waiting', 'approved', 'refused', 'replaced'], true) ? $state : 'waiting';

        return view('seller_payouts::admin.accounts', [
            'accounts' => SellerPayoutAccount::query()->where('state', $state)->with(['business.owner', 'decider'])->orderBy('created_at', $state === 'waiting' ? 'asc' : 'desc')->orderBy('id')->paginate((int) PayoutSettings::get('per_page'))->withQueryString(),
            'state' => $state, 'waiting' => SellerPayoutAccount::query()->where('state', 'waiting')->count(),
        ]);
    }

    public function acceptAccount(Request $request, string $account): RedirectResponse
    {
        return $this->account($account, true, null, $request);
    }

    public function refuseAccount(PayoutNoteRequest $request, string $account): RedirectResponse
    {
        return $this->account($account, false, (string) $request->validated('note'), $request);
    }

    public function settings(): View
    {
        return view('seller_payouts::admin.settings', ['settings' => PayoutSettings::all(), 'defaults' => PayoutSettings::defaults()]);
    }

    public function saveSettings(PayoutSettingsRequest $request): RedirectResponse
    {
        PayoutSettings::save($request->values(), (string) $request->validated('change_reason'));

        return redirect()->route('admin.seller_payouts.settings')->with('success', __('seller_payout.settings.saved'));
    }

    private function account(string $id, bool $yes, ?string $note, Request $request): RedirectResponse
    {
        try {
            PayoutAccounts::decide(SellerPayoutAccount::query()->findOrFail($id), $yes, $note, $request->user('admin')?->getKey());
        } catch (PayoutException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.seller_payouts.accounts')->with('success', __('seller_payout.done.account_'.($yes ? 'approved' : 'refused')));
    }

    private function find(string $number): SellerPayout
    {
        return SellerPayout::query()->where('number', $number)->firstOrFail();
    }

    private function act(string $number, string $done, Closure $step): RedirectResponse
    {
        $to = redirect()->route('admin.seller_payouts.show', $number);

        try {
            $step($this->find($number));
        } catch (PayoutException|OnlinePaymentException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        }

        return $to->with('success', __('seller_payout.done.'.$done));
    }
}
