{{-- M39.01 Rentals (/panel/rentals): what has to be done today first, then all of them. Needs $rentals, $today, $money, $counts, $state, $search, $vehicles, $hasRates. Added by hand (batch 24). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('transport.rental.booking.manage'); $all = array_sum($counts); @endphp
<x-layouts.panel :title="__('rentals.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('rentals.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('rentals.intro') }}</p></div>
        @if ($may && $vehicles > 0)<a href="{{ route('panel.rentals.create') }}" class="btn-primary">+ {{ __('rentals.new') }}</a>@endif
    </div>
    @include('rentals::partials.nav', ['at' => 'list'])

    @if ($vehicles === 0)
        <div class="card text-gray-600"><p>{{ __('rentals.no_vehicles') }}</p>@if (Access::allows('transport.vehicle.vehicle.manage') && Route::has('panel.vehicles.create'))<p class="mt-2"><a href="{{ route('panel.vehicles.create') }}" class="btn-secondary">{{ __('vehicles.new') }}</a></p>@endif</div>
    @elseif (! $hasRates && Access::allows('transport.rental.settings.manage'))
        <p class="card mb-4 text-sm">{{ __('rentals.no_rates') }} <a href="{{ route('panel.rentals.rates') }}" class="btn-link">{{ __('rentals.nav.rates') }}</a></p>
    @endif

    @foreach ($today as $key => $list)
        @continue ($list->isEmpty())
        <section class="mb-4" aria-labelledby="today-{{ $key }}">
            <h2 id="today-{{ $key }}" @class(['mb-1 font-semibold', 'text-rose-700' => $key === 'late'])>{{ __('rentals.today.'.$key) }} ({{ Display::number($list->count()) }})</h2>
            <ul @class(['card divide-y divide-gray-100 !p-0', '!border-rose-300' => $key === 'late'])>@foreach ($list as $rental)@include('rentals::partials.item', ['rental' => $rental, 'money' => $money[$rental->getKey()]])@endforeach</ul>
        </section>
    @endforeach

    @if ($all > 0)
        <h2 class="mb-2 mt-6 font-semibold">{{ __('rentals.all') }}</h2>
        <form method="GET" action="{{ route('panel.rentals.index') }}" class="mb-3 flex flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $search }}" class="input sm:max-w-xs" placeholder="{{ __('rentals.search') }}" aria-label="{{ __('ui.search') }}">
            <select name="state" class="input !w-auto" aria-label="{{ __('rentals.state') }}"><option value="">{{ __('rentals.every_state') }} ({{ Display::number($all) }})</option>@foreach ($counts as $key => $count)<option value="{{ $key }}" @selected($state === $key)>{{ __('rentals.states.'.$key) }} ({{ Display::number($count) }})</option>@endforeach</select>
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        @if ($rentals->isEmpty())
            <p class="card text-gray-600">{{ __('ui.no_match') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($rentals as $rental)@include('rentals::partials.item', ['rental' => $rental, 'money' => $money[$rental->getKey()]])@endforeach</ul>
            <div class="mt-4">{{ $rentals->links() }}</div>
        @endif
    @elseif ($vehicles > 0)
        <p class="card text-gray-600">{{ __('rentals.none') }}</p>
    @endif
</x-layouts.panel>
