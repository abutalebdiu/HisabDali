{{-- M28.02 Where the weather on the page comes from and how old it is. Needs $weather, $sample, $stale, $fetched. Added by hand (batch 25). --}}
@php use App\Support\Display; @endphp
@if (! $weather)<p class="mb-3 text-sm text-gray-600">{{ __('crop_alerts.no_weather') }}</p>
@else
    @if ($sample)<p class="mb-1 text-sm font-medium text-amber-800">{{ __('crop_alerts.agenda.sample') }}</p>@endif
    <p class="mb-3 text-xs text-gray-500">{{ __('crop_alerts.agenda.fetched', ['time' => Display::digits($fetched->setTimezone('Asia/Dhaka')->format('d-m-Y H:i'))]) }}. @if ($stale){{ __('crop_alerts.agenda.stale') }}@endif</p>
@endif
