<?php

namespace App\Modules\ServiceMembers\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\ServiceMembers\Models\ServiceMembership;
use App\Modules\ServiceMembers\Requests\MemberPayRequest;
use App\Modules\ServiceMembers\Support\MemberException;
use App\Modules\ServiceMembers\Support\MemberOrders;
use App\Modules\ServiceMembers\Support\Members;
use App\Modules\ServiceMembers\Support\MemberSavings;
use App\Modules\ServiceMembers\Support\MemberSettings;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * M81.16 The buyer's own side (/account/service_membership): what a
 * membership costs and gives, buying it, what it saved, and the receipt. One
 * is found only among the signed-in person's own. Added by hand (batch 48).
 */
class MembershipController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->person($request);
        $now = Members::of($user);
        $rows = ServiceMembership::query()->where('user_id', $user->getKey())->with('payments')->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get();

        return $this->own(view('service_members::site.index', [
            'now' => $now, 'saved' => $now === null ? null : MemberSavings::sum($now), 'rows' => $rows, 'why' => MemberOrders::whyNot($user), 'gives' => MemberSettings::gives(),
            'price' => (int) MemberSettings::get('price_paisa'), 'months' => (int) MemberSettings::get('months'), 'providers' => MemberSettings::providers(), 'fee' => MemberSettings::feePaisa(),
            'last' => MemberOrders::last((string) $user->getKey(), null), 'offices' => Members::officesOf($user),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['seen' => ['required', 'integer', 'min:1'], 'office' => ['nullable', 'string', Rule::in(['me', ...array_keys(Members::officesOf($this->person($request)))])]],
            ['seen' => __('service_members.errors.price_changed'), 'office' => __('service_members.errors.office')]);

        try {
            $order = MemberOrders::place($this->person($request), (int) $data['seen'], ($data['office'] ?? 'me') === 'me' ? null : $data['office']);
        } catch (MemberException $e) {
            return redirect()->route('account.service_membership')->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('account.service_membership.show', $order);
    }

    public function show(Request $request, string $membership): Response
    {
        $row = MemberOrders::mine($this->person($request), $membership);
        // The jobs of an office are seen by those who manage it now, not by somebody who only bought this once.
        $sees = $row->isPaid() && ($row->service_office_id === null || isset(Members::officesOf($this->person($request))[$row->service_office_id]));

        return $this->own(view('service_members::site.show', [
            'order' => $row, 'tries' => OwnPayments::of('service_member', (string) $row->getKey()), 'methods' => SmsPurchaseSettings::methods(), 'payTo' => InvoicePayments::payTo(), 'support' => SmsPurchaseSettings::get('support_mobile'),
            'saved' => $sees ? MemberSavings::sum($row) : null, 'bills' => $sees ? MemberSavings::rows($row) : null,
        ]));
    }

    /** The money was sent by hand: an admin compares the transaction ID. */
    public function pay(MemberPayRequest $request, string $membership): RedirectResponse
    {
        return $this->act($request, $membership, 'sent', fn (ServiceMembership $row) => MemberOrders::pay($row, $request->safe()->only(['method', 'sender_account', 'txn_id', 'paid_on']), (string) $this->person($request)->getKey()));
    }

    /** To the payment company with the sum of the order, never with one that came from the form. */
    public function online(Request $request, string $membership): RedirectResponse
    {
        $row = MemberOrders::mine($this->person($request), $membership);
        $gateway = $request->validate(['gateway' => ['required', 'string', 'in:bkash,nagad,card,test']], [], ['gateway' => __('platform_pay.way')])['gateway'];
        $page = route('account.service_membership.show', $row);

        try {
            $url = OwnPayments::begin('service_member', $row, fn (ServiceMembership $o) => $o->load('payments')->canPay(), $gateway, null, (string) $this->person($request)->getKey());
        } catch (OnlinePaymentException $e) {
            $own = 'platform_pay.errors.'.$e->reason;

            return redirect()->to($page)->withErrors(['online' => trans()->has($own) ? __($own) : $e->userMessage()]);
        }

        return $url === null ? redirect()->to($page)->with('status', __('platform_pay.already')) : redirect()->away($url);
    }

    public function cancel(Request $request, string $membership): RedirectResponse
    {
        return $this->act($request, $membership, 'cancelled', MemberOrders::cancel(...));
    }

    public function receipt(Request $request, string $membership): Response
    {
        $row = MemberOrders::mine($this->person($request), $membership);
        abort_unless($row->isPaid(), 404);

        return $this->own(view('service_members::site.receipt', ['order' => $row, 'payment' => $row->approved(), 'person' => $this->person($request), 'support' => SmsPurchaseSettings::get('support_mobile')]));
    }

    // -------------------------------------------------------------- inside

    private function act(Request $request, string $id, string $done, Closure $step): RedirectResponse
    {
        $row = MemberOrders::mine($this->person($request), $id);
        $to = redirect()->route('account.service_membership.show', $row);

        try {
            $step($row);
        } catch (MemberException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('status', __('service_members.done.'.$done));
    }

    private function person(Request $request): User
    {
        /** @var User $user the "auth" middleware saw to it */
        $user = $request->user();

        return $user;
    }

    /** Not left behind in the browser for the next one at the same phone. */
    private function own(View $view): Response
    {
        return response($view)->header('Cache-Control', 'no-store, private');
    }
}
