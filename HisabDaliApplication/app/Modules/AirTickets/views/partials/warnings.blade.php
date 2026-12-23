{{-- M44.04 The registration of the agency has to stand on every receipt; said here, never on the receipt itself. Needs $warnings (TravelSettings::warnings). Added by hand (batch 27). --}}
@foreach ($warnings as $warning)
    <p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $warning }}
        @if (Route::has('panel.travel_packages.settings'))@allowed('service.travel.package.manage')<a href="{{ route('panel.travel_packages.settings') }}" class="underline">{{ __('air_tickets.licence_link') }}</a>@endallowed @endif</p>
@endforeach
