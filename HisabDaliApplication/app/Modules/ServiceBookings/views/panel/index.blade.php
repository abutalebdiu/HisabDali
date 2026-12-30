{{-- M81.05 Bookings the open business was asked for (/panel/service_bookings): what needs an answer first, then the jobs of today (and those whose day has gone without an end) with their next button, the coming days, the old ones. Needs $provider, $waiting, $today, $coming, $old. Added by hand (batch 22). --}}
<x-layouts.panel :title="__('service_booking.panel.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('service_booking.panel.title') }}</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('service_booking.panel.intro') }}</p>
    @if (! $provider?->isActive())
        <p class="card mb-4 text-sm">{{ __('service_booking.panel.'.($provider ? 'not_active' : 'no_provider')) }} @allowed('commerce.service.profile.view')<a href="{{ route('panel.service_provider.show') }}" class="btn-link">{{ __('service_booking.panel.to_provider') }}</a>@endallowed</p>
    @endif
    @includeIf('service_bills::partials.stopped')
    @include('service_ratings::partials.standing')
    @include('service_offices::partials.panel_link')
    @include('service_changes::partials.questions', ['side' => 'panel'])
    @includeIf('service_warranty::partials.waiting')
    @foreach (['waiting' => $waiting, 'today' => $today, 'coming' => $coming] as $key => $asks)
        <h2 class="mt-6 mb-2 font-semibold">{{ __('service_booking.panel.'.$key) }}@if ($asks->isNotEmpty()) ({{ App\Support\Display::number($asks->count()) }})@endif</h2>
        @if ($asks->isEmpty())
            <p class="text-sm text-gray-600">{{ __('service_booking.panel.'.$key.'_none') }}</p>
        @else
            <ul class="space-y-3">@foreach ($asks as $ask)@include('service_bookings::partials.row')@endforeach</ul>
        @endif
    @endforeach
    @if ($old->isNotEmpty())
        <h2 class="mt-6 mb-2 font-semibold">{{ __('service_booking.panel.old') }}</h2>
        <ul class="space-y-3">@foreach ($old as $ask)@include('service_bookings::partials.row')@endforeach</ul>
        <div class="mt-4">{{ $old->links() }}</div>
    @endif
</x-layouts.panel>
