{{-- M18.03 The buyer's order still waits for its money: until when, the button, and how the last try ended. Needs $order (ShopOrder) with parts. Added by hand (batch 15). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\OnlinePayment; use App\Modules\SellerOrders\Models\SellerOrder; use App\Support\Display;
    $unpaid = $order->payment_method === 'cod' ? collect() : $order->parts->where('state', SellerOrder::UNPAID);
    $last = $order->payment_method === 'cod' ? null : OnlinePayment::query()->where('shop_order_id', $order->getKey())->orderByDesc('created_at')->orderByDesc('id')->first();
    $by = $unpaid->min('pay_by');
    $back = $last?->refunds->whereNull('seller_order_id')->first();
@endphp
@if ($back)
    <p class="rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ __('online_payment.part.refund_'.($back->state === 'done' ? 'done' : 'due'), ['amount' => Money::show($back->amount_paisa), 'why' => __('online_payment.reasons.'.$back->reason), 'time' => Display::digits(($back->done_at ?? $back->due_by)->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')), 'ref' => $back->reference]) }}</p>
@endif
@if ($last?->state === OnlinePayment::REVIEW)
    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900" role="status">{{ __('online_payment.buyer.review') }}</section>
@elseif ($unpaid->isNotEmpty())
    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-6" role="status">
        <h2 class="font-semibold text-amber-950">{{ __('online_payment.buyer.title') }}</h2>
        @if ($last && in_array($last->state, [OnlinePayment::FAILED, OnlinePayment::CANCELLED], true))<p class="mt-1 text-sm font-medium text-red-700">{{ __('online_payment.buyer.'.$last->state) }}</p>
        @elseif ($last && $last->state === OnlinePayment::WAITING && $last->checked_at)<p class="mt-1 text-sm text-amber-900">{{ __('online_payment.buyer.asking') }}</p>@endif
        @if ($by->isFuture())
            <p class="mt-1 text-sm text-amber-900">{{ __('online_payment.buyer.until', ['time' => Display::digits($by->copy()->timezone('Asia/Dhaka')->format('H:i'))]) }}</p>
            <form method="POST" action="{{ route('shop.order.pay', $order->number) }}" class="mt-4">
                @csrf
                <button type="submit" class="btn-primary h-12 w-full justify-center text-base sm:w-auto">{{ __('online_payment.buyer.pay', ['amount' => Money::show((int) $unpaid->sum('total_paisa')), 'way' => __('site.checkout.payments.'.$order->payment_method.'.title')]) }}</button>
            </form>
        @else
            <p class="mt-1 text-sm text-amber-900">{{ __('online_payment.buyer.over') }}</p>
        @endif
    </section>
@endif
