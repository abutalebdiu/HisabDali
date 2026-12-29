{{-- M68 The tabs of a caterer or community centre. $at: calendar, list, money, halls, packages, settings. Added by hand (batch 40). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'calendar' => ['panel.event_bookings.index', 'service.events.booking.view'], 'list' => ['panel.event_bookings.list', 'service.events.booking.view'], 'money' => ['panel.event_money.index', 'service.events.money.view'],
        'packages' => ['panel.event_packages.index', 'service.events.package.view'], 'halls' => ['panel.event_halls.index', 'service.events.package.view'], 'settings' => ['panel.event_bookings.settings', 'service.events.booking.manage'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('event_bookings.title') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('event_bookings.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
