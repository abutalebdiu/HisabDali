{{-- M69.01 Rooms to clean first (/panel/hotel_rooms/cleaning): who comes or leaves today, one press each. No names. Needs $rows, $shuts. Added by hand (batch 41). --}}
@php use App\Support\Access\Access; use App\Support\Display; $cleans = Access::allows('service.hotel.room.clean'); $dirty = $rows->filter(fn ($r) => ! $r['room']->isTidy())->count(); @endphp
<x-layouts.panel :title="__('hotel_rooms.nav.cleaning')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('hotel_rooms.nav.cleaning') }}</h1>
    @include('hotel_rooms::partials.nav', ['at' => 'cleaning'])
    @if ($rows->isEmpty())<p class="card max-w-2xl">{{ __('hotel_rooms.none') }}</p>
    @else<p class="mb-3 text-gray-700">{{ $dirty === 0 ? __('hotel_rooms.clean.all') : __('hotel_rooms.clean.left', ['n' => Display::number($dirty)]) }}</p>
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($rows as $row)@php $room = $row['room']; @endphp
            <li class="flex items-center justify-between gap-3 px-4 py-3"><div class="min-w-0"><p><a href="{{ route('panel.hotel_rooms.show', $room) }}" class="text-lg font-semibold">{{ $room->label() }}</a> <span class="text-sm text-gray-600">{{ $room->type?->name }}</span></p>
                <p class="flex flex-wrap gap-x-3 text-sm"><span class="{{ $room->isTidy() ? 'text-gray-600' : 'font-medium text-amber-800' }}">{{ __('hotel_rooms.clean.'.($room->isTidy() ? 'clean' : 'dirty')) }}</span>
                    @if ($row['comes'])<span class="text-emerald-800">{{ __('hotel_rooms.clean.comes') }}</span>@endif @if ($row['leaves'])<span class="text-gray-700">{{ __('hotel_rooms.clean.leaves') }}</span>@elseif ($row['in'])<span class="text-gray-600">{{ __('hotel_rooms.clean.in') }}</span>@endif
                    @if ($shuts->has($room->id))<span class="text-rose-700">{{ __('hotel_rooms.shut.now', ['why' => $shuts[$room->id]->first()->why]) }}</span>@endif</p></div>
                @if ($cleans)@include('hotel_rooms::partials.clean')@endif</li>@endforeach</ul>@endif
</x-layouts.panel>
