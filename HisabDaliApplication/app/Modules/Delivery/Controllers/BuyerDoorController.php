<?php

namespace App\Modules\Delivery\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Delivery\Requests\PickupDayRequest;
use App\Modules\Delivery\Support\DoorCodes;
use App\Modules\Delivery\Support\PickupPlans;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\ShopOrders\Support\OrderAccess;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M19.02, M19.03 What the buyer does on their own order page: another code, the day they come. Whose order it is: OrderAccess. Added by hand (batch 14). */
class BuyerDoorController extends Controller
{
    public function newCode(string $number, string $part): RedirectResponse
    {
        return $this->act($number, $part, 'new_code', DoorCodes::again(...));
    }

    public function day(PickupDayRequest $request, string $number, string $part): RedirectResponse
    {
        return $this->act($number, $part, 'day', fn ($row) => PickupPlans::choose($row, (string) $request->validated('comes_on')));
    }

    private function act(string $number, string $partNumber, string $done, Closure $step): RedirectResponse
    {
        $part = OrderAccess::part($number, $partNumber);
        $to = redirect()->to(route('shop.order', $number).'#'.$partNumber);

        try {
            $step($part);
        } catch (SellerOrderException $e) {
            return $to->withErrors(['order' => $e->userMessage()]);
        }

        return $to->with('status', __('delivery.buyer.done.'.$done));
    }
}
