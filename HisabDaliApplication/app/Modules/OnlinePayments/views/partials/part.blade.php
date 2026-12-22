{{--
    M18.03, M18.04 The online money of one seller's part of an order; nothing
    for an order paid at the door. Needs $part (SellerOrder) and $side:
    buyer, seller or admin. Added by hand (batch 15).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\PaymentHold; use App\Modules\OnlinePayments\Models\PaymentRefund; use App\Modules\OnlinePayments\Support\Holds; use App\Support\Display;
@endphp
@if ($part->isOnline())
    @php
        $hold = Holds::of($part);
        $refunds = PaymentRefund::query()->where('seller_order_id', $part->getKey())->orderBy('created_at')->get();
        $day = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
        $figures = $hold && $side !== 'buyer' && $hold->state === PaymentHold::HELD ? Holds::figures($hold) : null;
    @endphp
    @if ($hold || $refunds->isNotEmpty())
        <div class="mt-3 space-y-1 rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-700">
            @if ($hold)
                <p class="font-medium text-gray-900">{{ __('online_payment.part.paid', ['amount' => Money::show($hold->amount_paisa), 'way' => $hold->payment->gatewayLabel()]) }}</p>
                @if ($side === 'buyer')
                    @if ($hold->state === PaymentHold::HELD && ! $part->isSold())<p>{{ __('online_payment.part.safe') }}</p>@endif
                    @if ($hold->payment->txn_id)<p class="text-xs text-gray-500">{{ __('online_payment.fields.txn_id') }}: <span class="font-mono">{{ $hold->payment->txn_id }}</span></p>@endif
                @else
                    <p>{{ __('online_payment.hold_states.'.$hold->state) }}@if ($hold->state === PaymentHold::HELD && ($why = Holds::whyNot($hold)) !== null): {{ __('online_payment.not_yet.'.$why) }}@if ($why === 'days') ({{ $day($hold->release_from) }})@endif @endif</p>
                    @if ($figures)<p>{{ __('online_payment.part.will_get', ['net' => Money::show($figures['net']), 'kept' => Money::show($figures['withheld'] + $figures['fee'])]) }}</p>@endif
                    @if ($hold->state === PaymentHold::RELEASED)<p>{{ __('online_payment.part.got', ['net' => Money::show($hold->released_paisa), 'kept' => Money::show($hold->kept()), 'ref' => $hold->reference]) }}</p>@endif
                    @if ($side === 'admin')<p><a href="{{ route('admin.online_payments.show', $hold->payment->number) }}" class="btn-link !px-0 font-mono !text-indigo-700">{{ $hold->payment->number }}</a></p>@endif
                @endif
            @endif
            @foreach ($refunds as $refund)
                <p @class(['text-emerald-800' => $refund->state === PaymentRefund::DONE, 'text-amber-900' => $refund->state !== PaymentRefund::DONE])>{{ __('online_payment.part.refund_'.($refund->state === PaymentRefund::DONE ? 'done' : 'due'), ['amount' => Money::show($refund->amount_paisa), 'why' => __('online_payment.reasons.'.$refund->reason), 'time' => $day($refund->state === PaymentRefund::DONE ? $refund->done_at : $refund->due_by), 'ref' => $refund->reference]) }}</p>
            @endforeach
        </div>
    @endif
@endif
