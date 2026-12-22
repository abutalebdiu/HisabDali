<?php

namespace App\Modules\OrderChanges\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OrderChanges\Requests\OrderChangeRequest;
use App\Modules\OrderChanges\Support\OrderChanges;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M17.08 The seller writes the real weight or price of an order, or takes that back. Added by hand (batch 14). */
class OrderChangeController extends Controller
{
    public function store(OrderChangeRequest $request, SellerOrder $sellerOrder): RedirectResponse
    {
        $to = redirect()->route('panel.seller_orders.show', $sellerOrder);

        try {
            $change = OrderChanges::write(CurrentBusiness::get(), $sellerOrder, $request->wanted(), (string) $request->validated('change_reason'), $request->validated('note'), (string) $request->user()->getKey());
        } catch (SellerOrderException $e) {
            return $to->withInput()->with('error', $e->userMessage())->withErrors(['change' => $e->userMessage()]);
        }

        return $to->with('success', __('order_change.done.'.($change->needs_yes ? 'asked' : 'changed'), ['number' => $sellerOrder->number]));
    }

    public function withdraw(Request $request, SellerOrder $sellerOrder): RedirectResponse
    {
        $to = redirect()->route('panel.seller_orders.show', $sellerOrder);

        try {
            OrderChanges::withdraw($sellerOrder, (string) $request->user()->getKey());
        } catch (SellerOrderException $e) {
            return $to->with('error', $e->userMessage());
        }

        return $to->with('success', __('order_change.done.withdrawn'));
    }
}
