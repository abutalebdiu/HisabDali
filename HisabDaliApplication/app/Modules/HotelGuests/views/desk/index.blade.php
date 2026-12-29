{{-- M69.03 The desk (/panel/hotel_desk): who comes, who leaves, who is here. Needs what HotelDeskController::index gives. Added by hand (batch 41). --}}
@php use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('hotel_desk.'.$k, $v); $manage = Access::allows('service.hotel.guest.manage'); @endphp
<x-layouts.panel :title="$w('title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="text-sm text-gray-600">{{ $w('intro') }}</p></div>
        <div class="flex flex-wrap gap-2">
            @if ($manage && Access::allows('service.hotel.booking.manage'))<a href="{{ route('panel.hotel_stays.create', ['from' => $today, 'nights' => 1, 'desk' => 1]) }}" class="btn-primary">+ {{ $w('walk_in') }}</a>@endif
            <a href="{{ route('panel.hotel_guests.index') }}" class="btn-secondary">{{ $w('book') }}</a>
        </div>
    </div>
    <div class="grid max-w-5xl gap-4 lg:grid-cols-2">
        @foreach (['coming' => $coming, 'leaving' => $leaving, 'here' => $here] as $way => $stays)
            <section @class(['lg:col-span-2' => $way === 'here'])><h2 class="mb-2 font-semibold">{{ $w($way) }} <span class="font-normal text-gray-600">({{ Display::number($stays->count()) }})</span></h2>
                @if ($stays->isEmpty())<p class="card text-sm text-gray-600">{{ $w('no_'.$way) }}</p>
                @else<ul class="card divide-y divide-gray-100 !p-0">@foreach ($stays as $stay)@include('hotel_guests::desk._stay')@endforeach</ul>@endif</section>
        @endforeach
    </div>
</x-layouts.panel>
