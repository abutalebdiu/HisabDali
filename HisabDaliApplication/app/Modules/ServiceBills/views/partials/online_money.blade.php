{{--
    M81.09 The online money of a bill, for the provider (panel, page of a booking). Needs $bill. Warns while the buyer may be paying, and says
    what comes, when, less what; nothing at all when nobody paid online. Added by hand (batch 23).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\OnlinePayment; use App\Modules\OnlinePayments\Models\PaymentHold; use App\Modules\OnlinePayments\Support\Holds; use App\Modules\SellerPayouts\Support\PayoutAccounts;
    use App\Modules\ServiceBills\Support\BillOnline; use App\Support\Access\Access; use App\Support\Display;
    $tries = BillOnline::of($bill);
    $hold = $tries->contains(fn (OnlinePayment $p) => $p->isPaid()) ? Holds::ofBill($bill) : null;
    $running = $bill->isOpen() && $tries->isNotEmpty() && BillOnline::running($bill);
    $money = $hold !== null && (Access::allows('commerce.seller.dues.view') || Access::allows('commerce.service.money.view'));
@endphp
@if ($hold || $running)
    <div class="mt-4 space-y-1 rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-700" id="online_money">
        @if ($running)<p class="font-medium text-amber-900" role="status">{{ __('service_online.panel.'.($tries->contains(fn (OnlinePayment $p) => $p->state === OnlinePayment::REVIEW) ? 'review' : 'running')) }}</p>@endif
        @if ($hold)
            <p class="font-medium text-gray-900">{{ __('service_online.panel.paid', ['amount' => Money::show($hold->amount_paisa), 'way' => $hold->payment->gatewayLabel()]) }}</p>
        @endif
        @if ($money && $hold->state === PaymentHold::HELD)
            @php $why = Holds::whyNot($hold); $f = Holds::figures($hold); @endphp
            <p>{{ __('service_online.panel.will_get', ['net' => Money::show($f['net']), 'kept' => Money::show($f['withheld'] + $f['fee'])]) }} {{ $why === null ? __('service_online.panel.ready') : __('online_payment.not_yet.'.$why) }}@if ($why === 'days') ({{ Display::digits($hold->release_from->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }})@endif</p>
            @if (PayoutAccounts::current((string) $hold->business_id) === null && PayoutAccounts::waiting((string) $hold->business_id) === null)<p class="text-amber-900">{{ __('service_online.panel.account') }} <a href="{{ route('panel.seller_payouts.index') }}" class="font-medium underline">{{ __('service_online.panel.account_link') }}</a></p>@endif
        @elseif ($money && $hold->state === PaymentHold::RELEASED)
            <p>{{ __('service_online.panel.got', ['net' => Money::show($hold->released_paisa), 'kept' => Money::show($hold->kept()), 'ref' => $hold->reference]) }}</p>
        @endif
        @if ($money)<p><a href="{{ route('panel.online_money.index') }}" class="underline">{{ __('service_online.panel.link') }}</a></p>@endif
    </div>
@endif
