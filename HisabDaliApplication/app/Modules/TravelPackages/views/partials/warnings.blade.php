{{-- M44.01 A licence of the agency that is not written or over; only on the agency's own pages. Needs $warnings. Added by hand (batch 27). --}}
@if ($warnings !== [])
    <div class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="note">
        @foreach ($warnings as $warning)<p>{{ $warning }}</p>@endforeach
        @allowed('service.travel.package.manage')<a href="{{ route('panel.travel_packages.settings') }}" class="font-medium underline">{{ __('travel_packages.settings.title') }}</a>@endallowed
    </div>
@endif
