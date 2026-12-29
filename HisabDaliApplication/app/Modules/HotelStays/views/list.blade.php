{{-- M69.02 The list of bookings (/panel/hotel_stays/list?tab=…&q=…). First made by hisab:crud, then changed by hand (batch 41); no sums. Needs $stays, $words, $tab, $tabs. --}}
@php use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('hotel_stays.nav.list')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('hotel_stays.nav.list') }}</h1>@if (Access::allows('service.hotel.booking.manage'))<a href="{{ route('panel.hotel_stays.create') }}" class="btn-primary">+ {{ __('hotel_stays.new') }}</a>@endif</div>
    @include('hotel_stays::partials.nav', ['at' => 'list'])
    <form method="GET" action="{{ route('panel.hotel_stays.list') }}" class="mb-3 flex max-w-xl gap-2" role="search"><input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('hotel_stays.list.search') }}" aria-label="{{ __('hotel_stays.list.search') }}"><button type="submit" class="btn-secondary shrink-0">{{ __('ui.search') }}</button></form>
    @if ($words === '')<div class="mb-3 flex flex-wrap gap-2 text-sm">@foreach ($tabs as $key)<a href="{{ route('panel.hotel_stays.list', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $tab === $key, 'bg-gray-100 text-gray-700' => $tab !== $key])>{{ __('hotel_stays.list.tabs.'.$key) }}</a>@endforeach</div>@endif
    <section class="card max-w-3xl !p-0">
        @if ($stays->isEmpty())<p class="p-4 text-gray-600">{{ __('hotel_stays.list.none') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($stays as $stay)
            <li><a href="{{ route('panel.hotel_stays.show', $stay) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ $stay->guest() }}</span>
                <span class="block text-sm text-gray-700">{{ $stay->daysLabel() }} · {{ __('hotel_stays.rooms', ['rooms' => $stay->roomsLabel()]) }}</span><span class="block text-xs text-gray-500">{{ $stay->peopleLabel() }} · {{ Display::digits($stay->code()) }}</span></span>@include('hotel_stays::partials.state')</a></li>
        @endforeach</ul>@endif
    </section>
    <div class="mt-3 max-w-3xl">{{ $stays->links() }}</div>
</x-layouts.panel>
