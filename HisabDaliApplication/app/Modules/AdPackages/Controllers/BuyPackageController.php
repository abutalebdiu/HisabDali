<?php

namespace App\Modules\AdPackages\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\AdPackages\Models\AdPackageOrder;
use App\Modules\AdPackages\Requests\AdPackageBuyRequest;
use App\Modules\AdPackages\Requests\AdPackagePayRequest;
use App\Modules\AdPackages\Support\AdPackageException;
use App\Modules\AdPackages\Support\AdPackageOrders;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\PlatformPay\Support\OwnPayments;
use App\Modules\SmsPurchases\Support\SmsPurchaseSettings;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M80.12 The business's package of ads (/panel/ad_package): what runs now, what can be bought and for how many months, the order with the ways to pay, and the receipt. An order is found only among those of the open business. Added by hand (batch 22). */
class BuyPackageController extends Controller
{
    public function index(): View
    {
        $business = $this->business();
        $id = (string) $business->getKey();
        $running = AdPackages::running($id);

        return view('ad_packages::panel.index', [
            'running' => $running, 'until' => AdPackages::paidUntil($id), 'used' => $running === null ? 0 : AdPackages::used($id), 'onTop' => $running === null ? 0 : AdPackages::onTop($id)->count(),
            'packages' => AdPackages::offered(), 'months' => AdPackageOrders::monthsList(), 'why' => AdPackageOrders::whyNot($business),
            'orders' => AdPackageOrder::query()->where('business_id', $id)->with('payments')->orderByDesc('created_at')->orderByDesc('id')->paginate(10),
        ]);
    }

    public function store(AdPackageBuyRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $order = AdPackageOrders::place($this->business(), $this->person($request), (string) $data['package'], (int) $data['months'], (int) $data['seen']);
        } catch (AdPackageException $e) {
            return redirect()->route('panel.ad_package.index')->withErrors(['package' => $e->userMessage()]);
        }

        return redirect()->route('panel.ad_package.order', $order);
    }

    public function order(string $order): View
    {
        return view('ad_packages::panel.order', [
            'order' => AdPackageOrders::mine($this->business(), $order), 'methods' => SmsPurchaseSettings::methods(), 'payTo' => InvoicePayments::payTo(), 'support' => SmsPurchaseSettings::get('support_mobile'),
            'until' => AdPackages::paidUntil((string) $this->business()->getKey()),
        ]);
    }

    /** The money was sent by hand: an admin compares the transaction ID. */
    public function pay(AdPackagePayRequest $request, string $order): RedirectResponse
    {
        return $this->act($order, 'sent', fn (AdPackageOrder $row) => AdPackageOrders::pay($row, $request->safe()->only(['method', 'sender_account', 'txn_id', 'paid_on']), (string) $this->person($request)->getKey()));
    }

    /** To the payment company with the sum of the order, never with one that came from the form. */
    public function online(Request $request, string $order): RedirectResponse
    {
        $row = AdPackageOrders::mine($this->business(), $order);
        $gateway = $request->validate(['gateway' => ['required', 'string', 'in:bkash,nagad,card,test']], [], ['gateway' => __('platform_pay.way')])['gateway'];
        $page = route('panel.ad_package.order', $row);

        try {
            $url = OwnPayments::begin('ad_package', $row, fn (AdPackageOrder $o) => $o->load('payments')->canPay(), $gateway, (string) $row->business_id, (string) $this->person($request)->getKey());
        } catch (OnlinePaymentException $e) {
            $own = 'platform_pay.errors.'.$e->reason;

            return redirect()->to($page)->withErrors(['online' => trans()->has($own) ? __($own) : $e->userMessage()]);
        }

        return $url === null ? redirect()->to($page)->with('success', __('platform_pay.already')) : redirect()->away($url);
    }

    public function cancel(string $order): RedirectResponse
    {
        return $this->act($order, 'cancelled', AdPackageOrders::cancel(...));
    }

    public function receipt(string $order): View
    {
        $row = AdPackageOrders::mine($this->business(), $order);
        abort_unless($row->isPaid(), 404);

        return view('ad_packages::panel.receipt', ['order' => $row, 'payment' => $row->approved(), 'business' => $this->business(), 'support' => SmsPurchaseSettings::get('support_mobile')]);
    }

    // -------------------------------------------------------------- inside

    private function act(string $id, string $done, Closure $step): RedirectResponse
    {
        $row = AdPackageOrders::mine($this->business(), $id);
        $to = redirect()->route('panel.ad_package.order', $row);

        try {
            $step($row);
        } catch (AdPackageException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('ad_package.done.'.$done));
    }

    private function business(): Business
    {
        /** @var Business $business the "business" middleware saw to it */
        $business = CurrentBusiness::get();

        return $business;
    }

    private function person(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
