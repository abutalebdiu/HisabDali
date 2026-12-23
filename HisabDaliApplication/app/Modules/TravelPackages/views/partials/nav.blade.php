{{-- M44 Links between the pages of a travel agency. Needs $at (packages, bookings, travellers, settings). Added by hand (batch 27). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'packages' => Access::allows('service.travel.package.view') ? 'panel.travel_packages.index' : null,
        'bookings' => Access::allows('service.travel.booking.view') ? 'panel.travel_bookings.index' : null,
        'travellers' => Access::allows('service.travel.traveller.view') ? 'panel.travellers.index' : null,
        'settings' => Access::allows('service.travel.package.manage') ? 'panel.travel_packages.settings' : null,
    ], fn ($route) => $route !== null && Route::has($route));
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('travel_packages.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('travel_packages.nav.'.$key) }}</a>
    @endforeach
</nav>
