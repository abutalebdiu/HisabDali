{{-- M82.02 All orders of a day (/panel/rest_orders/day?day=). Needs $orders, $day. Added by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('rest_orders.day.title')">
    <a href="{{ route('panel.rest_orders.index') }}" class="btn-link !px-0">← {{ __('rest_orders.title') }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rest_orders.day.title') }}</h1>
    <form method="GET" action="{{ route('panel.rest_orders.day') }}" class="mb-4 flex max-w-md items-end gap-2"><div class="flex-1"><label for="day" class="label">{{ __('rest_orders.day.day') }}</label><input type="date" id="day" name="day" value="{{ $day }}" class="input"></div><button type="submit" class="btn-secondary">{{ __('rest_orders.day.see') }}</button></form>
    @if ($orders->isEmpty())<p class="card max-w-2xl">{{ __('rest_orders.day.none') }}</p>
    @else<ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($orders as $order)<li><a href="{{ route('panel.rest_orders.show', $order) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span><span class="font-medium">{{ $order->tokenText() }}. {{ $order->atTable() ? $order->place() : __('rest_orders.kinds.'.$order->kind) }}</span>
        <span class="block text-sm text-gray-600">{{ Display::digits($order->opened_at->setTimezone('Asia/Dhaka')->format('H:i')) }} · {{ $order->joined_into ? __('rest_orders.day.joined') : __('rest_orders.states.'.$order->state) }}@if ($order->waiter) · {{ $order->waiter->name }}@endif @if ($order->party) · {{ $order->party->name }}@endif</span></span><span class="shrink-0 font-medium">{{ Money::show($order->foodPaisa()) }}</span></a></li>@endforeach</ul><div class="mt-4 max-w-2xl">{{ $orders->links() }}</div>@endif
</x-layouts.panel>
