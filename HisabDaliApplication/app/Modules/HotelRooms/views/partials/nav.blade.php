{{-- M69 The tabs of the rooms of a hotel. $at: rooms, types, prices, cleaning. Added by hand (batch 41). --}}
@php $tabs = ['rooms' => 'panel.hotel_rooms.index', 'types' => 'panel.hotel_room_types.index', 'prices' => 'panel.hotel_rates.index', 'cleaning' => 'panel.hotel_rooms.cleaning']; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('hotel_rooms.title') }}">
    @foreach ($tabs as $key => $route)<a href="{{ route($route) }}" @if ($at === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $at === $key, 'bg-gray-100 text-gray-700' => $at !== $key])>{{ __('hotel_rooms.nav.'.$key) }}</a>@endforeach
</nav>
