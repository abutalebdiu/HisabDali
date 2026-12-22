{{--
    M22.04 On the buyer's own order page: SMS about this order on or off, shown only when some may be sent.
    Needs $order (ShopOrder with parts.business). Added by hand (batch 15).
--}}
@php
    use App\Modules\OrderMessages\Support\BuyerChoices; use App\Modules\OrderMessages\Support\OrderEvents; use App\Modules\OrderMessages\Support\OrderSmsSender;
    $may = $order->parts->contains(fn ($part) => collect(OrderEvents::optional())->contains(fn ($event) => OrderSmsSender::payer($part, $event) !== null));
@endphp
@if ($may)
    @php $stopped = BuyerChoices::smsStopped($order); @endphp
    <form method="POST" action="{{ route('shop.order.sms', $order->number) }}" class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-700">
        @csrf
        <input type="hidden" name="sms" value="{{ $stopped ? 1 : 0 }}">
        <span class="min-w-0 flex-1">{{ __('order_messages.mine.'.($stopped ? 'sms_off' : 'sms_on')) }}</span>
        <button type="submit" class="btn-secondary h-10">{{ __('order_messages.mine.'.($stopped ? 'start' : 'stop')) }}</button>
    </form>
@endif
