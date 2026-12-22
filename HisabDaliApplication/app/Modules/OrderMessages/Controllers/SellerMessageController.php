<?php

namespace App\Modules\OrderMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OrderMessages\Models\OrderSms;
use App\Modules\OrderMessages\Requests\SellerMessagesRequest;
use App\Modules\OrderMessages\Support\OrderEvents;
use App\Modules\OrderMessages\Support\OrderMessageSettings;
use App\Modules\OrderMessages\Support\OrderSmsSender;
use App\Modules\OrderMessages\Support\OrderTexts;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M22.04 The SMS a seller sends their buyers from their own bought SMS (/panel/seller/messages). Added by hand (batch 15). */
class SellerMessageController extends Controller
{
    public function edit(): View
    {
        $business = CurrentBusiness::get();
        $rows = [];

        foreach (OrderEvents::OF_BUYER as $event => $row) {
            $example = (string) OrderTexts::make(OrderEvents::BUYER, $row['keys'][0], 'sms', 'bn', OrderTexts::example('bn', (string) $business->name));
            $rows[$event] = ['example' => $example, 'segments' => SmsText::segments($example), 'byPlatform' => OrderMessageSettings::on(OrderEvents::BUYER, $event, 'sms')];
        }

        return view('order_messages::panel.edit', [
            'rows' => $rows,
            'chosen' => OrderMessageSettings::ofSeller($business),
            'balance' => SmsWallet::balance($business),
            'month' => OrderSmsSender::month($business)[OrderSms::SELLER],
            'canSave' => Access::allows('commerce.seller.delivery.update'),
            'last' => OrderSms::query()->where('business_id', $business->getKey())->with('order')->orderByDesc('created_at')->orderByDesc('id')->limit((int) OrderMessageSettings::get('per_page'))->get(),
        ]);
    }

    public function update(SellerMessagesRequest $request): RedirectResponse
    {
        $events = (array) ($request->validated('events') ?? []);
        OrderMessageSettings::saveSeller(CurrentBusiness::get(), $events);

        return redirect()->route('panel.seller_messages.edit')->with('success', __('order_messages.panel.saved', ['count' => Display::number(count($events))]));
    }
}
