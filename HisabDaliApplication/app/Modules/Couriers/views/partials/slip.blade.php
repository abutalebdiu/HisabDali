{{-- M19.04 The courier's number on the packing slip. Needs $order. Added by hand (batch 17). --}}
@php $parcel = \App\Modules\Couriers\Support\Parcels::of($order); @endphp
@if ($parcel?->shownNo())<p class="mt-3 rounded border border-gray-300 px-3 py-2 text-sm">{{ $parcel->courier->label() }}: <span class="font-mono text-lg font-semibold">{{ $parcel->shownNo() }}</span></p>@endif
