<?php

namespace App\Modules\OrderChanges\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OrderChanges\Support\OrderChanges;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\ShopOrders\Support\OrderAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M17.08 The buyer says yes or no to another weight or price; whose order it is is decided by OrderAccess. Added by hand (batch 14). */
class BuyerAnswerController extends Controller
{
    public function __invoke(Request $request, string $number, string $part): RedirectResponse
    {
        $row = OrderAccess::part($number, $part);
        $yes = $request->validate(['answer' => ['required', 'in:yes,no']])['answer'] === 'yes';
        $to = redirect()->to(route('shop.order', $number).'#'.$part);

        try {
            OrderChanges::answer($row, $yes, $request->user()?->getKey());
        } catch (SellerOrderException $e) {
            return $to->withErrors(['order' => $e->userMessage()]);
        }

        return $to->with('status', __('order_change.done.'.($yes ? 'yes' : 'no'), ['number' => $part]));
    }
}
