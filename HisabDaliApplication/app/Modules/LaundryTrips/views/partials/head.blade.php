{{-- M43.04 What a trip is, for the lists. Needs $trip, $sees (address and mobile), $due (paisa by order). Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $pay = $due[(string) $trip->order_id] ?? 0; @endphp
<span class="block font-medium">{{ __('laundry_trips.kinds.'.$trip->kind) }}: {{ $trip->name() }}@if ($trip->order) <span class="font-normal text-gray-600">· {{ __('laundry_work.order', ['n' => $trip->order->number()]) }}</span>@endif</span>
@if ($sees && $trip->address)<span class="block text-sm text-gray-800">{{ $trip->address }}</span>@endif
<span class="block text-sm text-gray-600">{{ collect([$trip->area?->name, $trip->timeText(), $trip->misses > 0 ? __('laundry_trips.misses', ['n' => Display::number($trip->misses)]) : null])->filter()->implode(' · ') }}</span>
@if ($trip->note)<span class="block text-sm text-gray-600">{{ $trip->note }}</span>@endif
@if (! $trip->isFetch() && $trip->isOpen())
    @if ($pay > 0)<span class="block text-sm font-medium text-gray-900">{{ __('laundry_trips.to_take', ['sum' => Money::show($pay)]) }}</span>@endif
    @if ($trip->order?->state !== 'ready')<span class="block text-sm text-amber-900">{{ __(in_array($trip->order?->state, ['delivered', 'cancelled'], true) ? 'laundry_trips.order_'.$trip->order->state : 'laundry_trips.not_ready_yet') }}</span>@endif
@endif
