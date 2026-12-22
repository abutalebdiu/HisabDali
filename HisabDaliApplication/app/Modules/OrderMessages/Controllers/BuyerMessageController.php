<?php

namespace App\Modules\OrderMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OrderMessages\Requests\BuyerMessagesRequest;
use App\Modules\OrderMessages\Support\BuyerChoices;
use App\Modules\OrderMessages\Support\OrderEvents;
use App\Modules\ShopOrders\Support\OrderAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M22.04 What a buyer wants to hear about their orders; a visitor, whether one order may send SMS. Added by hand (batch 15). */
class BuyerMessageController extends Controller
{
    public function edit(Request $request): View
    {
        return view('order_messages::site.edit', [
            'optional' => OrderEvents::optional(),
            'must' => array_values(array_diff(array_keys(OrderEvents::OF_BUYER), OrderEvents::optional())),
            'stopped' => BuyerChoices::stoppedBy($request->user()),
        ]);
    }

    public function update(BuyerMessagesRequest $request): RedirectResponse
    {
        BuyerChoices::save($request->user(), (array) ($request->validated('events') ?? []));

        return redirect()->route('account.messages.edit')->with('status', __('order_messages.mine.saved'));
    }

    /** One order's SMS off or on again; whose order it is is decided by OrderAccess. */
    public function sms(Request $request, string $number): RedirectResponse
    {
        $order = OrderAccess::find($number);
        $wanted = $request->boolean('sms');
        BuyerChoices::setSms($order, $wanted);

        return redirect()->route('shop.order', $order->number)->with('status', __('order_messages.mine.'.($wanted ? 'started' : 'stopped')));
    }
}
