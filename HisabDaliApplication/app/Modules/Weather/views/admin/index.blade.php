{{--
    M28.01 The weather service (/admin/weather). Added by hand (batch 25).
    Needs $on, $chosen, $row (WeatherService), $today (calls), $services (key => a key is there), $settings, $defaults, $needed, $need, $places. A saved key is never shown.
--}}
@php
    use App\Modules\Weather\Support\Services; use App\Modules\Weather\Support\WeatherSettings; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.weather.update');
    $time = fn ($at) => $at === null ? __('weather_admin.state.never') : Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
    $save = 'btn-primary !bg-indigo-600 hover:!bg-indigo-700';
    $hours = (int) $settings['every_hours'];
    $names = array_map(fn ($key) => __('weather_admin.services.'.$key.'.name'), array_combine(array_keys($services), array_keys($services)));
@endphp
<x-layouts.admin :title="__('weather_admin.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('weather_admin.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('weather_admin.intro') }}</p>

    <section class="card mb-4">
        <h2 class="font-semibold">{{ __('weather_admin.state.title') }} <span @class(['ml-1 rounded-full px-2 py-0.5 text-xs font-medium', 'bg-emerald-100 text-emerald-800' => $on, 'bg-gray-200 text-gray-700' => ! $on])>{{ __('weather_admin.state.'.($on ? 'on' : 'off')) }}</span></h2>
        <p class="text-sm text-gray-600">{{ $row->label() }}@if ($row->isPaused()) · <span class="font-medium text-red-700">{{ __('weather_admin.state.paused', ['time' => $time($row->paused_until)]) }}</span>@endif</p>
        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-3">
            <div><dt class="text-gray-500">{{ __('weather_admin.state.calls') }}</dt><dd class="font-semibold">{{ __('weather_admin.state.calls_of', ['count' => Display::number($today['calls']), 'most' => Display::number($settings['calls_a_day'])]) }}</dd></div>
            <div><dt class="text-gray-500">{{ __('weather_admin.state.failed') }}</dt><dd class="font-semibold">{{ Display::number($today['failed']) }}</dd></div>
            <div><dt class="text-gray-500">{{ __('weather_admin.state.refused') }}</dt><dd @class(['font-semibold', 'text-red-700' => $today['refused'] > 0])>{{ Display::number($today['refused']) }}</dd></div>
            <div><dt class="text-gray-500">{{ __('weather_admin.state.last_ok') }}</dt><dd>{{ $time($row->last_ok_at) }}</dd></div>
            <div><dt class="text-gray-500">{{ __('weather_admin.state.last_error') }}</dt><dd>{{ $time($row->last_error_at) }}@if ($row->last_error) · {{ __('weather_admin.faults.'.$row->last_error) }}@endif</dd></div>
            <div><dt class="text-gray-500">{{ __('weather_admin.state.need') }}</dt><dd>{{ __('weather_admin.state.need_note', ['places' => Display::number($needed), 'hours' => Display::number($hours), 'calls' => Display::number($need)]) }}@if ($need > (int) $settings['calls_a_day']) <span class="font-medium text-red-700">{{ __('weather_admin.state.too_few') }}</span>@endif</dd></div>
        </dl>
    </section>

    @if ($may)
        <form method="POST" action="{{ route('admin.weather.service') }}" class="card mb-4 max-w-3xl space-y-4" novalidate autocomplete="off">
            @csrf
            @method('PUT')
            <h2 class="font-semibold">{{ __('weather_admin.choose.title') }}</h2>
            <x-form.select name="service" :label="__('weather_admin.choose.service')" :value="$chosen" :options="$names" required />
            <ul class="space-y-1 text-sm text-gray-600">@foreach ($services as $key => $has)<li><span class="font-medium text-gray-800">{{ $names[$key] }}</span>@if ($key !== 'fake') ({{ __('weather_admin.choose.'.($has ? 'key_there' : 'key_none')) }})@endif: {{ __('weather_admin.services.'.$key.'.about') }}</li>@endforeach</ul>
            <div>
                <label for="api_key" class="label">{{ __('weather_admin.choose.api_key') }}</label>
                <input id="api_key" type="password" name="api_key" maxlength="200" class="input font-mono" autocomplete="new-password" spellcheck="false">
                <p class="help">{{ __('weather_admin.choose.key_help') }}</p>
                @error('api_key')<p class="error">{{ $message }}</p>@enderror
            </div>
            <x-form.checkbox name="forget" :label="__('weather_admin.choose.forget')" />
            <x-form.checkbox name="on" :label="__('weather_admin.choose.on')" :checked="(bool) $settings['on']" :help="__('weather_admin.choose.on_help')" />
            <button type="submit" class="{{ $save }}">{{ __('weather_admin.choose.save') }}</button>
        </form>

        <form method="POST" action="{{ route('admin.weather.test') }}" class="card mb-4 max-w-3xl">
            @csrf
            <input type="hidden" name="service" value="{{ $chosen }}">
            <h2 class="font-semibold">{{ __('weather_admin.test.title') }}: {{ $names[$chosen] }}</h2>
            <p class="help">{{ __('weather_admin.test.intro') }}</p>
            <button type="submit" class="btn-secondary mt-2">{{ __('weather_admin.test.button') }}</button>
        </form>
    @endif

    <form method="POST" action="{{ route('admin.weather.settings') }}" class="card mb-4 max-w-3xl space-y-5" novalidate>
        @csrf
        @method('PUT')
        <h2 class="font-semibold">{{ __('weather_admin.settings.title') }}</h2>
        @foreach (WeatherSettings::GROUPS as $group => $keys)
            <fieldset>
                <legend class="font-medium">{{ __('weather_admin.settings.groups.'.$group) }}</legend>
                <p class="help">{{ __('weather_admin.settings.notes.'.$group) }}</p>
                <div class="mt-2 grid gap-4 sm:grid-cols-2">
                    @foreach ($keys as $key)<x-form.number :name="$key" :label="__('weather_admin.settings.fields.'.$key)" :value="$settings[$key]" :decimals="0" :help="__('weather_admin.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />@endforeach
                </div>
            </fieldset>
        @endforeach
        @if ($may)<button type="submit" class="{{ $save }}">{{ __('weather_admin.settings.save') }}</button>@else<p class="help">{{ __('weather_admin.settings.only') }}</p>@endif
    </form>

    <section class="card">
        <h2 class="font-semibold">{{ __('weather_admin.places.title') }}</h2>
        <p class="help">{{ __('weather_admin.places.note') }}</p>
        @if ($places->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('weather_admin.places.none') }}</p>
        @else
            <div class="mt-2 overflow-x-auto"><table class="w-full text-left text-sm">
                <thead><tr class="border-b border-gray-200 text-gray-600"><th class="py-2 pr-3">{{ __('weather_admin.places.name') }}</th><th class="py-2 pr-3">{{ __('weather_admin.places.fetched') }}</th><th class="py-2">{{ __('weather_admin.places.state') }}</th></tr></thead>
                <tbody>
                    @foreach ($places as $place)
                        @php
                            $wanted = ($place->needed_at?->gte(now()->subHours(3)) ?? false) || ($place->wanted_at?->gte(now()->subHour()) ?? false);
                            $state = match (true) { ! $wanted => 'idle', $place->fetched_at === null => 'waiting', $place->fetched_at->lt(now()->subHours($hours * (int) WeatherSettings::get('stale_times'))) => 'old', default => 'fresh' };
                        @endphp
                        <tr class="border-b border-gray-100"><td class="py-2 pr-3">{{ $place->label() }}</td><td class="py-2 pr-3">{{ $time($place->fetched_at) }}</td><td @class(['py-2', 'text-red-700' => $state === 'old', 'text-amber-800' => $state === 'waiting', 'text-gray-500' => $state === 'idle'])>{{ __('weather_admin.places.'.$state) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
            <div class="mt-3">{{ $places->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
