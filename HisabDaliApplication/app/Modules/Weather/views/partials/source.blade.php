{{-- M28.01 Where the forecast comes from (Open-Meteo: CC BY 4.0; OpenWeather asks for its name too). Belongs on every page that shows a forecast. Needs $provider. Added by hand (batch 25). --}}
@php $links = ['open_meteo' => 'https://open-meteo.com/', 'openweather' => 'https://openweathermap.org/']; @endphp
@if (\Illuminate\Support\Facades\Lang::has('weather.sources.'.$provider))
    <p class="text-xs text-gray-500">{{ __('weather.source') }} @isset($links[$provider])<a href="{{ $links[$provider] }}" class="underline" rel="noopener noreferrer nofollow" target="_blank">{{ __('weather.sources.'.$provider) }}</a>@else{{ __('weather.sources.'.$provider) }}@endisset</p>
@endif
