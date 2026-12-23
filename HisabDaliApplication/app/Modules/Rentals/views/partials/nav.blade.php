{{-- M39 The pages of renting out. Needs $at (list, calendar, rates, settings, handover). Added by hand (batch 24). --}}
@php
    use App\Support\Access\Access;
    $may = Access::allows('transport.rental.settings.manage');
    $links = array_filter(['list' => 'panel.rentals.index', 'calendar' => 'panel.rentals.calendar', 'rates' => $may ? 'panel.rentals.rates' : null, 'settings' => $may ? 'panel.rentals.settings' : null, 'handover' => $may && Route::has('panel.rental_handovers.settings') ? 'panel.rental_handovers.settings' : null]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('rentals.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('rentals.nav.'.$key) }}</a>
    @endforeach
</nav>
