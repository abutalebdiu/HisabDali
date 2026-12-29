{{-- M69.04 "On the room", first step: which room? Only rooms with a guest; no sums. Needs $rooms, $in (room id => stay). Added by hand (batch 41). --}}
<x-layouts.panel :title="__('hotel_bills.room.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('hotel_bills.room.title') }}</h1>
    @if ($rooms->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('hotel_bills.room.nobody') }}</p>
    @else<p class="mb-2">{{ __('hotel_bills.room.pick') }}</p>
        <div class="grid max-w-3xl grid-cols-2 gap-3 sm:grid-cols-4">@foreach ($rooms as $room)<a href="{{ route('panel.hotel_bills.room', ['room' => (string) $room->getKey()]) }}" class="card block !py-4 text-center hover:bg-gray-50"><span class="block text-2xl font-semibold">{{ $room->label() }}</span><span class="block truncate text-sm text-gray-700">{{ $in[(string) $room->getKey()]->guest() }}</span></a>@endforeach</div>
    @endif
</x-layouts.panel>
