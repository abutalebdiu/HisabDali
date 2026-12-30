{{-- M81.16 The way to the offices that booked this provider, on top of its bookings. Draws nothing while there is none. Added by hand (batch 48). --}}
@allowed('commerce.service.plan.view')
    @if (\App\Modules\ServiceOffices\Support\OfficeMonthly::officesOf((string) \App\Support\Access\CurrentBusiness::id())->exists())
        <p class="mb-4 text-sm"><a href="{{ route('panel.service_offices.index') }}" class="btn-link !px-0">{{ __('service_offices.panel.title') }} →</a></p>
    @endif
@endallowed
