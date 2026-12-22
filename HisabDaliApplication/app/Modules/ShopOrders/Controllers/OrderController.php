<?php

namespace App\Modules\ShopOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\OrderReturns\Support\OrderReturnException;
use App\Modules\OrderReturns\Support\OrderReturns;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Requests\BuyerCancelRequest;
use App\Modules\ShopOrders\Requests\BuyerReturnRequest;
use App\Modules\ShopOrders\Support\OrderAccess;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * M17.03, M17.04 The buyer's order (PG-P16, PG-P17): where each seller's
 * part is, and what the buyer can do about it: call it off before it is
 * sent, say it came, send something back. Whose order it is is decided by
 * OrderAccess. Added by hand (batch 13).
 */
class OrderController extends Controller
{
    public function show(string $number): Response
    {
        $order = OrderAccess::find($number);

        return response()->view('shop_orders::order', [
            'order' => $order,
            'parts' => $order->parts->map(fn (SellerOrder $part) => [
                'part' => $part,
                'seller' => $part->business === null ? null : PublicListings::seller($part->business),
                'returns' => $part->isSold() ? OrderReturns::of($part) : collect(),
                'canReturn' => $part->isSold() && OrderReturns::current($part) === null ? OrderReturns::open($part) : [],
            ]),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function cancel(BuyerCancelRequest $request, string $number, string $part): RedirectResponse
    {
        $reason = (string) __('shop_order.cancel_reasons.'.$request->validated('reason'), [], 'bn');

        return $this->act($request, $number, $part, 'cancelled',
            fn (SellerOrder $row, ?string $userId) => SellerOrders::cancel($row->business, $row, $reason, $userId, 'buyer'));
    }

    public function got(Request $request, string $number, string $part): RedirectResponse
    {
        return $this->act($request, $number, $part, 'got', fn (SellerOrder $row, ?string $userId) => SellerOrders::buyerGot($row->business, $row, $userId));
    }

    public function askReturn(BuyerReturnRequest $request, string $number, string $part): RedirectResponse
    {
        return $this->act($request, $number, $part, 'return_asked', fn (SellerOrder $row, ?string $userId) => OrderReturns::ask(
            $row, $request->wanted(), (string) $request->validated('reason'), $request->validated('note'), $userId));
    }

    public function withdrawReturn(Request $request, string $number, string $part): RedirectResponse
    {
        return $this->act($request, $number, $part, 'return_withdrawn', function (SellerOrder $row, ?string $userId) {
            $return = OrderReturns::current($row);

            // Pressed twice, or the seller was quicker: the page shows how it stands.
            if ($return !== null) {
                OrderReturns::withdraw($return, $userId);
            }
        });
    }

    /** One step on one part of this visitor's own order, then back to it. */
    private function act(Request $request, string $number, string $partNumber, string $done, Closure $step): RedirectResponse
    {
        $part = OrderAccess::part($number, $partNumber);
        $to = redirect()->to(route('shop.order', $number).'#'.$partNumber);
        /** @var User|null $user */
        $user = $request->user();

        try {
            $step($part, $user === null ? null : (string) $user->getKey());
        } catch (SellerOrderException|OrderReturnException $e) {
            return $to->withInput()->withErrors(['order' => $e->userMessage()]);
        }

        return $to->with('status', __('shop_order.done.'.$done, ['number' => $partNumber]));
    }
}
