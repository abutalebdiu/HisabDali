<?php

namespace App\Modules\SellerOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Requests\OrderStatusRequest;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M15.08 "Where is my order": /shop/order-status. Anyone with the order
 * number and the mobile it was made with sees its steps, never the address.
 * A wrong number and a wrong mobile give the same answer. The number of the
 * whole order shows every seller's part (batch 13). Added by hand (batch
 * 12).
 */
class OrderStatusController extends Controller
{
    public function form(): View
    {
        return view('seller_orders::public.status', ['orders' => collect(), 'asked' => false]);
    }

    public function show(OrderStatusRequest $request): Response
    {
        $orders = SellerOrders::track((string) $request->validated('number'), (string) $request->validated('mobile'));

        return response()->view('seller_orders::public.status', [
            'orders' => $orders,
            'asked' => true,
            'number' => (string) $request->validated('number'),
            'sellers' => $orders->mapWithKeys(fn (SellerOrder $o) => [(string) $o->getKey() => $o->business === null ? '' : PublicListings::seller($o->business)['name']]),
        ], $orders->isEmpty() ? 404 : 200)->header('Cache-Control', 'no-store, private');
    }
}
