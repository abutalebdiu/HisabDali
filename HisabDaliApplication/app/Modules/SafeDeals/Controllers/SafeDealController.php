<?php

namespace App\Modules\SafeDeals\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Requests\SafeDealAccountRequest;
use App\Modules\SafeDeals\Requests\SafeDealFormRequest;
use App\Modules\SafeDeals\Support\SafeDealAccounts;
use App\Modules\SafeDeals\Support\SafeDealAds;
use App\Modules\SafeDeals\Support\SafeDealException;
use App\Modules\SafeDeals\Support\SafeDealGate;
use App\Modules\SafeDeals\Support\SafeDealPhotos;
use App\Modules\SafeDeals\Support\SafeDeals;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use App\Modules\SafeDeals\Support\SafeDealTroubles;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** M80.18 /account/safe_deals: the deals of a person as buyer and as seller, one with its next step, and the account for the money. 404 for all who have none while safe deals are shut. Written by hand: a process. Added by hand (batch 48). */
class SafeDealController extends Controller
{
    public function index(Request $request): Response
    {
        $this->mayLook($request);

        return $this->private('safe_deals::site.index', ['deals' => SafeDeal::query()->ofPerson($request->user())->with(['buyer:id,name', 'seller:id,name'])->orderByRaw("safe_deals.state IN ('done', 'off')")->orderByDesc('created_at')->orderByDesc('id')->paginate((int) SafeDealSettings::get('mine_per_page')), 'me' => $request->user(), 'open' => SafeDealGate::open()]);
    }

    /** What it is, what it costs and that the buyer has read it, before the seller is asked. */
    public function create(Request $request, string $ad): Response|RedirectResponse
    {
        SafeDealGate::open() || abort(404);
        $row = Ad::query()->with(['category.parent', 'user', 'photos'])->findOrFail($ad);
        $box = SafeDealAds::box($request->user(), $row);
        $box === null && abort(404);

        if ($box['deal'] !== null) {
            return redirect()->route('account.safe_deals.show', $box['deal']->number);
        }

        return $this->private('safe_deals::site.create', ['ad' => $row, 'box' => $box, 'key' => (string) Str::uuid7()]);
    }

    public function store(SafeDealFormRequest $request, string $ad): RedirectResponse
    {
        SafeDealGate::open() || abort(404);

        try {
            $deal = SafeDeals::ask($request->user(), $ad, $request->validated('words'), (string) $request->validated('form_key'));
        } catch (SafeDealException $e) {
            return redirect()->route('account.safe_deals.create', $ad)->withInput()->withErrors(['deal' => $e->userMessage()]);
        }

        return redirect()->route('account.safe_deals.show', $deal->number)->with('status', __('safe_deals.did.asked'));
    }

    public function show(Request $request, string $number): Response
    {
        $deal = SafeDeals::mine($request->user(), $number);
        $side = $deal->sideOf($request->user());

        return $this->private('safe_deals::site.show', [
            'deal' => $deal, 'side' => $side, 'trouble' => $deal->trouble(), 'reasons' => SafeDealTroubles::reasons($deal, $side), 'payments' => $side === SafeDeal::BUYER ? SafeDeals::payments($deal) : collect(),
            'ways' => $side === SafeDeal::BUYER && $deal->state === SafeDeal::AGREED && ! SafeDealGate::stopped() ? SafeDealGate::ways($deal->pay_paisa) : [], 'account' => $side === SafeDeal::SELLER ? SafeDealAccounts::current((string) $request->user()->getKey()) : null,
        ]);
    }

    public function photo(Request $request, string $number, string $photo): FileResponse
    {
        return SafeDealPhotos::show((string) SafeDeals::mine($request->user(), $number)->getKey(), $photo);
    }

    public function agree(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'agreed', fn (SafeDeal $d) => SafeDeals::agree($d, $request->user(), (string) $request->validated('way'), $request->words('way_words')));
    }

    public function pay(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        $deal = SafeDeals::mine($request->user(), $number);
        $to = redirect()->route('account.safe_deals.show', $deal->number);

        try {
            $url = SafeDeals::pay($deal, $request->user(), (string) $request->validated('gateway'));
        } catch (SafeDealException|OnlinePaymentException $e) {
            return $to->withErrors(['deal' => $e->userMessage()]);
        }

        return $url === null ? $to->with('status', __('safe_deals.did.paid')) : redirect()->away($url);
    }

    public function hand(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'handed', fn (SafeDeal $d) => SafeDeals::handOver($d, $request->user(), (string) $request->validated('code')));
    }

    public function code(Request $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'code', fn (SafeDeal $d) => SafeDeals::newCode($d, $request->user()));
    }

    public function send(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'sent', fn (SafeDeal $d) => SafeDeals::send($d, $request->user(), $request->words('courier_name'), $request->words('courier_no'), $request->photos()));
    }

    public function got(Request $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'got', fn (SafeDeal $d) => SafeDeals::got($d, $request->user()));
    }

    public function good(Request $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'good', fn (SafeDeal $d) => SafeDeals::good($d, $request->user()));
    }

    public function off(Request $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'off', fn (SafeDeal $d) => SafeDeals::callOff($d, $request->user()));
    }

    public function trouble(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'trouble', fn (SafeDeal $d) => SafeDealTroubles::open($d, $request->user(), (string) $request->validated('reason'), $request->words(), $request->photos()));
    }

    public function answer(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'answered', fn (SafeDeal $d) => SafeDealTroubles::answer($d, $request->user(), $request->words(), $request->photos()));
    }

    public function offer(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'offered', fn (SafeDeal $d) => SafeDealTroubles::offer($d, $request->user(), $request->back(), $request->goods()));
    }

    public function take(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'taken', fn (SafeDeal $d) => SafeDealTroubles::take($d, $request->user(), $request->back(), $request->goods()));
    }

    public function appeal(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'appealed', fn (SafeDeal $d) => SafeDealTroubles::appeal($d, $request->user(), $request->words()));
    }

    public function returned(Request $request, string $number): RedirectResponse
    {
        return $this->act($request, $number, 'returned', fn (SafeDeal $d) => SafeDealTroubles::returned($d, $request->user()));
    }

    public function account(Request $request): Response
    {
        $this->mayLook($request);

        return $this->private('safe_deals::site.account', ['account' => SafeDealAccounts::current((string) $request->user()->getKey())]);
    }

    public function saveAccount(SafeDealAccountRequest $request): RedirectResponse
    {
        $this->mayLook($request);
        SafeDealAccounts::save($request->user(), $request->account());

        return redirect()->route('account.safe_deals.account')->with('status', __('safe_deals.did.account'));
    }

    /** While they are shut these pages are only for whoever has a deal. */
    private function mayLook(Request $request): void
    {
        SafeDealGate::open() || SafeDeal::query()->ofPerson($request->user())->exists() || abort(404);
    }

    /** @param Closure(SafeDeal): mixed $do */
    private function act(Request $request, string $number, string $done, Closure $do): RedirectResponse
    {
        $deal = SafeDeals::mine($request->user(), $number);
        $to = redirect()->route('account.safe_deals.show', $deal->number);

        try {
            $do($deal);
        } catch (SafeDealException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('status', __('safe_deals.did.'.$done));
    }

    /** @param array<string, mixed> $data */
    private function private(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
