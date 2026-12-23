<?php

namespace App\Modules\SellerPayouts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commission\Support\DuesParts;
use App\Modules\SellerPayouts\Models\SellerPayout;
use App\Modules\SellerPayouts\Requests\PayoutAccountRequest;
use App\Modules\SellerPayouts\Support\PayoutAccounts;
use App\Modules\SellerPayouts\Support\PayoutSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M18.11 The seller's payouts and the account they go to (/panel/seller/payouts). Added by hand (batch 16). */
class SellerPayoutController extends Controller
{
    public function index(): View
    {
        $business = CurrentBusiness::get();

        return view('seller_payouts::panel.index', [
            'parts' => DuesParts::of($business),
            'account' => PayoutAccounts::current($business), 'waiting' => PayoutAccounts::waiting($business), 'refused' => \App\Modules\SellerPayouts\Models\SellerPayoutAccount::query()->where('business_id', $business->getKey())->latest('created_at')->latest('id')->first(),
            'payouts' => SellerPayout::query()->ofSeller($business)->where('state', '!=', SellerPayout::CANCELLED)->with('account')->orderByDesc('created_at')->orderByDesc('number')->paginate((int) PayoutSettings::get('per_page')),
        ]);
    }

    public function show(string $number): View
    {
        return view('seller_payouts::panel.show', ['payout' => SellerPayout::query()->ofSeller(CurrentBusiness::get())->where('state', '!=', SellerPayout::CANCELLED)->where('number', $number)->with(['account', 'holds.order', 'holds.bill.booking'])->firstOrFail()]);
    }

    public function account(PayoutAccountRequest $request): RedirectResponse
    {
        PayoutAccounts::submit(CurrentBusiness::get(), $request->account(), (string) $request->user()->getKey());

        return redirect()->route('panel.seller_payouts.index')->with('success', __('seller_payout.done.account_sent'));
    }
}
