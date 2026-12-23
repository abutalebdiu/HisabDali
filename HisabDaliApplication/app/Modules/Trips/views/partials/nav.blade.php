{{-- M39.04 Links between the pages of the trips. Needs $at. Added by hand (batch 24). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('trips.title') }}">
    @foreach (['list' => 'panel.trips.index', 'customers' => 'panel.trips.customers', 'report' => 'panel.trips.report'] as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('trips.nav.'.$key) }}</a>
    @endforeach
</nav>
