<?php

namespace App\Modules\OnlinePayments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Requests\DecisionRequest;
use App\Modules\OnlinePayments\Requests\MoneySentRequest;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Modules\OnlinePayments\Support\OnlinePaymentSettings;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Modules\SellerPayouts\Requests\PayoutNoteRequest;
use App\Modules\SellerPayouts\Support\PayoutSettings;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M18.03, M18.04 The admin's pages for money paid online: every payment,
 * those to look at, the money that may go to sellers, and what must go back
 * to buyers. No money moves here: the admin has the provider do it and
 * writes the provider's reference. Added by hand (batch 15).
 */
class OnlinePaymentController extends Controller
{
    public const TABS = ['review' => [OnlinePayment::REVIEW], 'paid' => [OnlinePayment::PAID], 'open' => [OnlinePayment::STARTED, OnlinePayment::WAITING],
        'not_paid' => [OnlinePayment::FAILED, OnlinePayment::CANCELLED, OnlinePayment::EXPIRED], 'all' => OnlinePayment::STATES];

    public function index(Request $request): View
    {
        $search = $this->search($request);
        $counts = OnlinePayment::query()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $counts = array_map(fn (array $states) => (int) collect($states)->sum(fn ($s) => $counts[$s] ?? 0), self::TABS);
        $tab = $request->query('show');
        $tab = is_string($tab) && isset(self::TABS[$tab]) ? $tab : ($search !== '' ? 'all' : ($counts['review'] > 0 ? 'review' : 'paid'));

        return view('online_payments::admin.index', [
            'payments' => OnlinePayment::query()->whereIn('state', self::TABS[$tab])->search($search)->with('shopOrder')->orderByDesc('created_at')->orderByDesc('id')
                ->paginate((int) OnlinePaymentSettings::get('per_page'))->withQueryString(),
            'counts' => $counts, 'tab' => $tab, 'search' => $search,
        ]);
    }

    public function show(string $number): View
    {
        $payment = OnlinePayment::query()->where('number', $number)->with(['shopOrder', 'events', 'refunds.order', 'holds.order', 'holds.bill.booking'])->firstOrFail();

        return view('online_payments::admin.show', ['payment' => $payment]);
    }

    public function decide(DecisionRequest $request, string $number): RedirectResponse
    {
        $payment = OnlinePayment::query()->where('number', $number)->firstOrFail();

        return $this->act(route('admin.online_payments.show', $number), 'decided', fn () => OnlinePayments::decide($payment, $request->validated('decision') === 'paid', (string) $request->validated('note'), $request->user('admin')?->getKey()));
    }

    /** Asks the company again, now. */
    public function ask(string $number): RedirectResponse
    {
        $payment = OnlinePayment::query()->where('number', $number)->firstOrFail();

        return $this->act(route('admin.online_payments.show', $number), 'asked', fn () => OnlinePayments::settle($payment));
    }

    /** Money for the sellers: what may go now first, then what still waits. */
    public function holds(Request $request): View
    {
        $search = $this->search($request);
        $tab = in_array($request->query('show'), ['due', 'held', 'released'], true) ? (string) $request->query('show') : 'due';
        $query = match ($tab) {
            'due' => Holds::ready()->orderBy('release_from'),
            'held' => PaymentHold::query()->withoutGlobalScope('business')->where('state', PaymentHold::HELD)->where(fn (Builder $q) => $q->whereNull('release_from')->orWhere('release_from', '>', now()))->orderBy('created_at'),
            default => PaymentHold::query()->withoutGlobalScope('business')->where('state', PaymentHold::RELEASED)->orderByDesc('released_at'),
        };
        $like = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($search)), '%_\\').'%';

        return view('online_payments::admin.holds', [
            'holds' => $query->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereHas('order', fn ($o) => $o->whereRaw('lower(number) like ?', [$like]))
                // A bill of a service, also by the number of its booking (M81.09).
                ->orWhereHas('bill', fn ($b) => $b->whereRaw('lower(service_bills.number) like ?', [$like])->orWhereHas('booking', fn ($s) => $s->whereRaw('lower(service_bookings.number) like ?', [$like])))
                ->orWhereRaw('lower(reference) like ?', [$like])->orWhereExists(fn ($b) => $b->from('businesses')->whereColumn('businesses.id', 'payment_holds.business_id')->whereRaw('lower(businesses.name) like ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%']))))
                ->with(['order', 'bill.booking', 'business', 'payment', 'payout'])->orderBy('payment_holds.id')->paginate((int) OnlinePaymentSettings::get('per_page'))->withQueryString(),
            'due' => (int) Holds::ready()->sum(\Illuminate\Support\Facades\DB::raw('amount_paisa - refund_paisa')),
            // With two people for a payout, one order alone cannot go past them (M18.11).
            'tab' => $tab, 'search' => $search, 'single' => ! PayoutSettings::get('two_people'),
        ]);
    }

    public function release(MoneySentRequest $request, string $hold): RedirectResponse
    {
        $row = PaymentHold::query()->withoutGlobalScope('business')->findOrFail($hold);

        if (PayoutSettings::get('two_people')) {
            return redirect()->route('admin.online_payments.holds')->with('error', __('online_payment.errors.by_payout'));
        }

        return $this->act(route('admin.online_payments.holds'), 'released', fn () => Holds::release($row, (string) $request->validated('reference'), (string) $request->validated('sent_on'), $request->user('admin')?->getKey()));
    }

    public function refunds(Request $request): View
    {
        $tab = $request->query('show') === 'done' ? 'done' : 'due';
        $states = $tab === 'done' ? [PaymentRefund::DONE] : PaymentRefund::OPEN;

        return view('online_payments::admin.refunds', [
            'refunds' => PaymentRefund::query()->whereIn('state', $states)->with(['payment.shopOrder', 'order.business'])->orderBy($tab === 'due' ? 'due_by' : 'done_at', $tab === 'due' ? 'asc' : 'desc')->orderBy('id')
                ->paginate((int) OnlinePaymentSettings::get('per_page'))->withQueryString(),
            'due' => (int) PaymentRefund::query()->whereIn('state', PaymentRefund::OPEN)->sum('amount_paisa'),
            'tab' => $tab,
        ]);
    }

    public function refunded(MoneySentRequest $request, string $refund): RedirectResponse
    {
        $row = PaymentRefund::query()->findOrFail($refund);

        return $this->act(route('admin.online_payments.refunds'), 'refunded', fn () => Refunds::done($row, (string) $request->validated('reference'), (string) $request->validated('sent_on'), $request->user('admin')?->getKey()));
    }

    /** M18.06 The company's server is asked to send it. */
    public function refundSend(Request $request, string $refund): RedirectResponse
    {
        return $this->heard(fn () => Refunds::send(PaymentRefund::query()->findOrFail($refund), $request->user('admin')?->getKey()));
    }

    /** Asks how it stands. */
    public function refundAsk(Request $request, string $refund): RedirectResponse
    {
        return $this->heard(fn () => Refunds::check(PaymentRefund::query()->findOrFail($refund), $request->user('admin')?->getKey()));
    }

    /** The admin saw on the company's page that it did not go. */
    public function refundNotSent(PayoutNoteRequest $request, string $refund): RedirectResponse
    {
        return $this->act(route('admin.online_payments.refunds'), 'refund_not_sent', fn () => Refunds::notSent(PaymentRefund::query()->findOrFail($refund), (string) $request->validated('note'), $request->user('admin')?->getKey()));
    }

    private function heard(Closure $step): RedirectResponse
    {
        try {
            $row = $step();
        } catch (OnlinePaymentException $e) {
            return redirect()->route('admin.online_payments.refunds')->with('error', $e->userMessage());
        }

        return redirect()->route('admin.online_payments.refunds')->with($row->state === PaymentRefund::DONE ? 'success' : 'info', __('online_payment.done.refund_'.$row->state));
    }

    private function search(Request $request): string
    {
        $search = $request->query('q');

        return is_string($search) ? mb_substr(trim($search), 0, 60) : '';
    }

    private function act(string $to, string $done, Closure $step): RedirectResponse
    {
        try {
            $step();
        } catch (OnlinePaymentException $e) {
            return redirect($to)->withInput()->with('error', $e->userMessage());
        }

        return redirect($to)->with('success', __('online_payment.done.'.$done));
    }
}
