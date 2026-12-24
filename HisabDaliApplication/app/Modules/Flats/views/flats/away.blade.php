{{-- M50.01 Flats put away. Needs $flats, $may. Added by hand (batch 31). --}}
<x-layouts.panel :title="__('flats.away.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('flats.away.title') }}</h1>
    @include('flats::partials.nav', ['at' => 'away'])
    @if ($flats->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('flats.away.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($flats as $flat)
            @php $last = $flat->people->where('kind', 'owner')->last(); @endphp
            <li class="flex items-center gap-3 px-4 py-3"><span class="min-w-0 flex-1"><a href="{{ route('panel.flats.show', $flat) }}" class="font-medium text-emerald-800">{{ $flat->label() }}</a>@if ($last)<span class="block text-sm text-gray-600">{{ __('flats.away.last', ['name' => $last->party?->name]) }}</span>@endif</span>
                @if ($may['manage'])<form method="POST" action="{{ route('panel.flats.back', $flat) }}">@csrf<button type="submit" class="btn-secondary">{{ __('flats.show.back') }}</button></form>@endif</li>
        @endforeach</ul>
    @endif
</x-layouts.panel>
