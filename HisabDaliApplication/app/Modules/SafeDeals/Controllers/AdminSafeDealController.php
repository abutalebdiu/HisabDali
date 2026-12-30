<?php

namespace App\Modules\SafeDeals\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\OnlinePayments\Requests\MoneySentRequest;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealPayout;
use App\Modules\SafeDeals\Models\SafeDealTrouble;
use App\Modules\SafeDeals\Requests\SafeDealFormRequest;
use App\Modules\SafeDeals\Support\SafeDealException;
use App\Modules\SafeDeals\Support\SafeDealGate;
use App\Modules\SafeDeals\Support\SafeDealMoney;
use App\Modules\SafeDeals\Support\SafeDealPhotos;
use App\Modules\SafeDeals\Support\SafeDeals;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use App\Modules\SafeDeals\Support\SafeDealTroubles;
use App\Modules\SellerPayouts\Support\PayoutSettings;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** M80.18 /admin/safe_deals: what waits for a decision, money that has to be sent, deals that stand still, and one deal with every step. Written by hand: a process. Added by hand (batch 48). */
class AdminSafeDealController extends Controller
{
    public const TABS = ['decide', 'pay', 'still', 'running', 'over'];

    public function index(Request $request): View
    {
        $counts = collect(self::TABS)->mapWithKeys(fn (string $tab) => [$tab => self::tab($tab)->count()])->all();
        $tab = $request->query('show');
        $tab = is_string($tab) && in_array($tab, self::TABS, true) ? $tab : (collect(self::TABS)->first(fn (string $t) => $counts[$t] > 0) ?? 'running');
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 60) : '';

        return view('safe_deals::admin.index', [
            'deals' => ($search === '' ? self::tab($tab) : SafeDeal::query()->search($search))->with(['buyer:id,name', 'seller:id,name', 'payout'])->orderByDesc('safe_deals.created_at')->orderByDesc('safe_deals.id')->paginate((int) SafeDealSettings::get('per_page'))->withQueryString(),
            'counts' => $counts, 'tab' => $tab, 'search' => $search, 'open' => SafeDealGate::open(), 'missing' => SafeDealGate::missing(),
        ]);
    }

    public function show(string $number): View
    {
        $deal = self::find($number)->load(['ad:id,number,title,state', 'buyer:id,name', 'seller:id,name', 'steps', 'troubles.photos', 'troubles.decider:id,name', 'troubles.finisher:id,name', 'photos', 'hold.payment.refunds', 'payout.account', 'payout.approver:id,name', 'payout.sender:id,name']);
        $me = (string) Auth::guard('admin')->id();

        return view('safe_deals::admin.show', ['deal' => $deal, 'trouble' => $deal->trouble(), 'own' => $deal->isOf($me), 'payments' => SafeDeals::payments($deal),
            'maySend' => ! PayoutSettings::get('two_people') || (string) $deal->payout?->approved_by !== $me, 'mayFinal' => (string) $deal->trouble()?->decided_by !== $me]);
    }

    public function photo(string $number, string $photo): Response
    {
        return SafeDealPhotos::show((string) self::find($number)->getKey(), $photo);
    }

    /** Every deal with its days and sums; names and numbers of people are not in it. */
    public function file(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $taka = fn (?int $paisa) => $paisa === null ? '' : number_format($paisa / 100, 2, '.', '');
            $day = fn ($at) => $at?->copy()->timezone('Asia/Dhaka')->format('Y-m-d H:i') ?? '';
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, array_values((array) __('safe_deals_admin.file')));

            foreach (SafeDeal::query()->with(['hold', 'payout'])->orderBy('created_at')->orderBy('id')->lazy(200) as $d) {
                $kept = $d->hold;
                // A reference that begins like a sum of a sheet stays words.
                \App\Support\Csv::put($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : (string) $v, [$d->number, $d->ad_number, $d->stateLabel(), $d->end_reason === null ? '' : __('safe_deals.off_why.'.$d->end_reason), $taka($d->price_paisa), $taka($d->pay_paisa), $taka($kept?->amount_paisa), $taka($kept?->refund_paisa), $taka($kept?->fee_paisa), $taka($kept?->released_paisa),
                    $d->payout?->reference ?? '', $day($d->created_at), $day($d->paid_at), $day($d->got_at), $day($d->ended_at), $day($d->payout?->sent_at)]));
            }

            fclose($out);
        }, 'safe-deals.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function look(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'look', fn (SafeDeal $d) => SafeDealTroubles::openByAdmin($d, $request->words(), self::admin()));
    }

    public function decide(SafeDealFormRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'decided', fn (SafeDeal $d) => SafeDealTroubles::decide($d, $request->back(), $request->goods(), $request->words(), self::admin()));
    }

    public function approve(string $number): RedirectResponse
    {
        return $this->act($number, 'approved', fn (SafeDeal $d) => SafeDealMoney::approve($d, (string) self::admin()->getKey()));
    }

    public function sent(MoneySentRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'sent', fn (SafeDeal $d) => SafeDealMoney::sent($d, (string) $request->validated('reference'), (string) $request->validated('sent_on'), (string) self::admin()->getKey(), $request->boolean('went')));
    }

    /** @return Builder<SafeDeal> */
    private static function tab(string $tab): Builder
    {
        return match ($tab) {
            'decide' => SafeDeal::query()->where('safe_deals.state', SafeDeal::TROUBLE)->whereHas('troubles', fn ($q) => $q->whereIn('state', [SafeDealTrouble::OPEN, SafeDealTrouble::APPEALED])),
            'pay' => SafeDeal::query()->whereHas('payout', fn ($q) => $q->where('state', '!=', SafeDealPayout::SENT)),
            'still' => SafeDeals::standing(),
            'running' => SafeDeal::query()->running(),
            default => SafeDeal::query()->whereIn('safe_deals.state', SafeDeal::OVER),
        };
    }

    private static function find(string $number): SafeDeal
    {
        return SafeDeal::query()->where('number', $number)->firstOrFail();
    }

    private static function admin(): User
    {
        $user = Auth::guard('admin')->user();
        assert($user instanceof User);

        return $user;
    }

    /** @param Closure(SafeDeal): mixed $do */
    private function act(string $number, string $done, Closure $do): RedirectResponse
    {
        $deal = self::find($number);
        $to = redirect()->route('admin.safe_deals.show', $deal->number);

        try {
            $do($deal);
        } catch (SafeDealException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return $to->with('success', __('safe_deals_admin.done.'.$done));
    }
}
