<?php

namespace App\Modules\Delivery\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Delivery\Models\DeliveryTry;
use App\Modules\Delivery\Requests\DeliveryTryRequest;
use App\Modules\Delivery\Support\DeliverySettings;
use App\Modules\Delivery\Support\DeliveryTries;
use App\Modules\Delivery\Support\PickupPlans;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M19.02 Today's own deliveries, made for a phone at the door: who, where,
 * how much to take, the code; and what the seller does with an order
 * between sending and finishing it. Finishing itself is a step of the order
 * (panel.seller_orders.delivered). Added by hand (batch 14).
 */
class SellerRoundController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $orders = SellerOrder::query()->where('state', SellerOrder::HANDED_OVER)->where('carrier_kind', 'own')->with(['lines.unit', 'business'])->orderBy('deliver_by')->orderBy('id')->get();
        // The last try of each order: its next day decides whether it is for today.
        $last = DeliveryTry::query()->whereIn('seller_order_id', $orders->modelKeys())->orderBy('try_no')->get()->keyBy('seller_order_id');
        [$later, $now] = $orders->partition(fn (SellerOrder $o) => ($last->get($o->getKey())?->next_on?->toDateString() ?? $today) > $today);

        return view('delivery::round.index', [
            'business' => $business,
            'orders' => $now->values(),
            'later' => $later->sortBy(fn (SellerOrder $o) => $last->get($o->getKey())->next_on)->values(),
            'last' => $last,
            'accounts' => MoneyAccounts::options(),
            'sum' => (int) $now->sum('total_paisa'),
            'canMove' => Access::allows('commerce.seller.order.update'),
            'canSet' => Access::allows('commerce.seller.delivery.update'),
            'sms' => DeliverySettings::sms($business),
        ]);
    }

    /** The code by SMS from the seller's own SMS balance, or not. */
    public function sms(Request $request): RedirectResponse
    {
        $on = $request->boolean('code_sms');

        DB::transaction(function () use ($on) {
            $business = CurrentBusiness::get()->newQuery()->lockForUpdate()->findOrFail(CurrentBusiness::get()->getKey());
            $was = DeliverySettings::sms($business);

            if ($was !== $on) {
                $business->forceFill(['settings' => [...(array) $business->settings, DeliverySettings::SMS => $on]])->save();
                Audit::record('commerce.seller.delivery.code_sms', $business, summary: __('delivery.audit.sms_'.($on ? 'on' : 'off'), [], 'bn'), changes: ['code_sms' => [$was, $on]], business: $business);
            }
        });

        return redirect()->route('panel.seller_round.index')->with('success', __('delivery.sms_saved.'.($on ? 'on' : 'off')));
    }

    /** The buyer was not there. */
    public function notGiven(DeliveryTryRequest $request, SellerOrder $sellerOrder): RedirectResponse
    {
        $to = redirect()->route($request->input('from') === 'round' ? 'panel.seller_round.index' : 'panel.seller_orders.show', $request->input('from') === 'round' ? [] : $sellerOrder);

        try {
            $try = DeliveryTries::record(CurrentBusiness::get(), $sellerOrder, (string) $request->validated('try_reason'), $request->validated('try_note'), $request->validated('next_on'), (string) $request->user()->getKey());
        } catch (SellerOrderException $e) {
            return $e->field === 'next_on' ? $to->withInput()->withErrors(['next_on' => $e->userMessage()]) : $to->with('error', $e->userMessage());
        }

        return $to->with('success', __('delivery.try.saved'.($try->next_on === null ? '_last' : ''), ['number' => $sellerOrder->number]));
    }

    /** Goods waiting at the counter are kept some days longer. */
    public function keepLonger(Request $request, SellerOrder $sellerOrder): RedirectResponse
    {
        $to = redirect()->route('panel.seller_orders.show', $sellerOrder);

        try {
            PickupPlans::keepLonger(CurrentBusiness::get(), $sellerOrder, (string) $request->user()->getKey());
        } catch (SellerOrderException $e) {
            return $to->with('error', $e->userMessage());
        }

        return $to->with('success', __('delivery.pickup.kept', ['number' => $sellerOrder->number]));
    }
}
