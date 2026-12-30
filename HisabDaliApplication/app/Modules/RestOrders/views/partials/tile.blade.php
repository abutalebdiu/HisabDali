{{-- M82.02 One open order on a tile of the floor. Needs $o (a row of Floor::of()), $many. Added by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<a href="{{ route('panel.rest_orders.show', $o->order) }}" class="mt-1 block rounded-lg {{ $many ? 'border border-amber-200 bg-white px-2 py-1' : '' }}">
    @if ($many)<span class="block text-xs text-gray-600">{{ __('rest_orders.one', ['n' => $o->order->tokenText()]) }}</span>@endif
    <span class="block font-medium">{{ $o->order->isOpen() ? Money::show($o->owed) : __('rest_orders.floor.paid') }}</span>
    <span class="block text-sm text-gray-700">{{ $o->since }}@if ($o->order->waiter) · {{ $o->order->waiter->name }}@endif</span>
    @if ($o->ready > 0)<span class="mt-1 inline-block rounded bg-emerald-700 px-2 py-0.5 text-sm font-medium text-white">{{ __('rest_orders.floor.ready') }}</span>@endif
    @if ($o->unsent > 0)<span class="block text-sm text-rose-700">{{ __('rest_orders.floor.unsent', ['n' => Display::number($o->unsent)]) }}</span>@elseif ($o->order->lines->isEmpty())<span class="block text-sm text-gray-600">{{ __('rest_orders.floor.empty_order') }}</span>@endif
</a>
