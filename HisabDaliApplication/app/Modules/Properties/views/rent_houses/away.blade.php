{{-- M55.01 Houses and units out of the lists. Needs $houses, $units, $may. Added by hand (batch 33). --}}
<x-layouts.panel :title="__('rent_houses.nav.away')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rent_houses.nav.away') }}</h1>
    @include('properties::partials.nav', ['at' => 'away'])
    @if ($houses->isEmpty() && $units->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('rent_houses.away_none') }}</p>@endif
    @foreach (['rent_houses' => $houses, 'rent_units' => $units] as $key => $rows)
        @if ($rows->isNotEmpty())<h2 class="mb-2 mt-4 font-semibold">{{ __($key.'.title') }}</h2>
            <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($rows as $row)<li class="flex items-center gap-3 px-4 py-3"><a href="{{ route('panel.'.$key.'.show', $row) }}" class="min-w-0 flex-1 font-medium text-emerald-800">{{ $key === 'rent_units' ? $row->fullLabel() : $row->label() }}</a>@if ($may['unit_manage'])<form method="POST" action="{{ route('panel.'.$key.'.back', $row) }}">@csrf<button type="submit" class="btn-secondary">{{ __('rent_houses.show.back') }}</button></form>@endif</li>@endforeach</ul>@endif
    @endforeach
</x-layouts.panel>
