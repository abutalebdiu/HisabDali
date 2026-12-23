{{-- M81 Links between the provider's own pages. Needs $at (key of the page). Added by hand (batch 22). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'bookings' => Access::allows('commerce.service.booking.view') && Route::has('panel.service_bookings.index') ? ['panel.service_bookings.index', __('panel.menu.service_bookings')] : null,
        'provider' => ['panel.service_provider.show', __('service_providers.title')],
        'prices' => ['panel.service_prices.index', __('service_providers.prices.title')],
        'times' => ['panel.service_times.index', __('service_providers.times.title')],
        'checks' => ['panel.service_checks.index', __('service_provider_checks.title')],
        'ratings' => Access::allows('commerce.service.booking.view') ? ['panel.service_ratings.index', __('panel.menu.service_ratings')] : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('panel.menu.services') }}">
    @foreach ($links as $key => [$route, $label])
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ $label }}</a>
    @endforeach
</nav>
