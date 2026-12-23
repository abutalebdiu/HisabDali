{{--
    M28.02 The alerts of the last 30 days (/panel/weather/alerts?show=open),
    the newest day first. Needs $days (day => alerts), $today, $open, $set,
    $weather, $crops, $canMark. Added by hand (batch 25).
--}}
@php
    use App\Modules\CropAlerts\Support\AlertWords; use App\Support\Access\Access;
@endphp
<x-layouts.panel :title="__('crop_alerts.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('crop_alerts.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('crop_alerts.intro') }}</p>
    @include('crop_alerts::partials.nav', ['at' => 'index'])

    @if (! $crops)<p class="card mb-3 text-sm text-gray-700">{{ __('crop_alerts.no_crops') }}</p>
    @elseif ((int) $set['notice'] !== 1)<p class="card mb-3 text-sm text-gray-700">{{ __('crop_alerts.off') }} @if (Access::allows('agri.weather.alert.manage'))<a href="{{ route('panel.crop_alerts.settings') }}" class="underline">{{ __('crop_alerts.nav.settings') }}</a>@endif</p>
    @elseif (! $weather)<p class="card mb-3 text-sm text-gray-700">{{ __('crop_alerts.no_weather') }}</p>@endif

    <nav class="mb-3 flex gap-2 text-sm" aria-label="{{ __('crop_alerts.title') }}">
        @foreach (['all' => null, 'open' => 'open'] as $key => $value)
            <a href="{{ route('panel.crop_alerts.index', array_filter(['show' => $value])) }}" @if ($open === ($key === 'open')) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $open === ($key === 'open'), 'border-gray-200 bg-white text-gray-700' => $open !== ($key === 'open')])>{{ __('crop_alerts.show.'.$key) }}</a>
        @endforeach
    </nav>

    @forelse ($days as $day => $alerts)
        <section class="mb-5" aria-labelledby="day-{{ $day }}">
            <h2 id="day-{{ $day }}" class="mb-2 text-sm font-semibold text-gray-700">{{ __('crop_alerts.told', ['day' => AlertWords::day($day, $today)]) }}</h2>
            <ul class="grid gap-3">
                @foreach ($alerts as $alert)
                    @include('crop_alerts::alerts._alert')
                @endforeach
            </ul>
        </section>
    @empty
        <p class="card text-gray-600">{{ __($open ? 'crop_alerts.empty_open' : 'crop_alerts.empty') }}</p>
    @endforelse
    <p class="mt-4 max-w-3xl text-xs text-gray-500">{{ __('crop_alerts.not_sure') }}</p>
</x-layouts.panel>
