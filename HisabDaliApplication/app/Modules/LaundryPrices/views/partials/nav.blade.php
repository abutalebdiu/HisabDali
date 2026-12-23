{{-- M43.02 Links between the pages of prices, clothes, kinds of work and rules of a laundry. Needs $at (key of the page). Added by hand (batch 27). --}}
@php
    $may = \App\Support\Access\Access::allows('service.laundry.price.manage');
    $links = array_filter(['prices' => 'panel.laundry_prices.index', 'garments' => 'panel.laundry_garments.index', 'works' => 'panel.laundry_works.index', 'settings' => $may ? 'panel.laundry_prices.settings' : null]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('laundry_prices.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('laundry_prices.nav.'.$key) }}</a>
    @endforeach
</nav>
