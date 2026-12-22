{{-- M19.04 The state of a parcel as a small label. Needs $parcel. Added by hand (batch 17). --}}
<span @class(['shrink-0 whitespace-nowrap rounded-full px-2 py-0.5 text-xs',
    'bg-amber-100 text-amber-900' => in_array($parcel->state, ['asked', 'held', 'partly'], true),
    'bg-sky-100 text-sky-900' => in_array($parcel->state, ['booked', 'with_courier', 'moving', 'out'], true),
    'bg-emerald-100 text-emerald-800' => $parcel->state === 'delivered',
    'bg-rose-100 text-rose-800' => in_array($parcel->state, ['returning', 'returned', 'lost'], true),
    'bg-gray-200 text-gray-700' => $parcel->state === 'cancelled'])>{{ $parcel->stateLabel() }}</span>@if ($parcel->isLate()) <span class="whitespace-nowrap rounded-full bg-rose-100 px-2 py-0.5 text-xs text-rose-800">{{ __('parcel.no_news') }}</span>@endif
