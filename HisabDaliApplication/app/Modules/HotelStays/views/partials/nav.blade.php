{{-- M69 The tabs of the bookings of a hotel. $at: calendar, list. Added by hand (batch 41). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['calendar' => ['panel.hotel_stays.index', 'service.hotel.booking.view'], 'list' => ['panel.hotel_stays.list', 'service.hotel.booking.view'], 'desk' => ['panel.hotel_desk.index', 'service.hotel.guest.view'], 'rooms' => ['panel.hotel_rooms.index', 'service.hotel.room.view']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('hotel_stays.title') }}">
    @foreach ($tabs as $key => [$route, $may])@if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if ($at === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $at === $key, 'bg-gray-100 text-gray-700' => $at !== $key])>{{ __('hotel_stays.nav.'.$key) }}</a>@endif @endforeach
</nav>
