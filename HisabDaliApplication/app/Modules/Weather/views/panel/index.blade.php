{{--
    M28.01 The weather of the farm (/panel/weather?place=…|district=…). Added by hand (batch 25).
    Needs $on, $spot, $home, $tabs (places of plots elsewhere), $district, $forecast (PlaceForecast or null), $names (plots here),
    $past (days that are over), $trouble (the service is paused), $districts. Shows what is kept; nothing on this page waits for the service.
--}}
@php
    use App\Modules\Weather\Support\DayForecast; use App\Modules\Weather\Support\Services; use App\Modules\Weather\Support\WorkAdvice; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $today = Services::today();
    $next = CarbonImmutable::parse($today)->addDay()->toDateString();
    $show = fn ($value, string $unit) => $value === null ? __('weather.not_told') : __('weather.'.$unit, ['value' => DayForecast::show($value)]);
    $name = fn (string $day) => match ($day) { $today => __('weather.today'), $next => __('weather.tomorrow'), default => CarbonImmutable::parse($day)->locale(app()->getLocale())->translatedFormat('l') };
    $chip = fn (bool $is) => 'shrink-0 rounded-lg border px-3 py-2 text-sm '.($is ? 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' : 'border-gray-200 bg-white text-gray-700');
    $first = $forecast?->day($today);
@endphp
<x-layouts.panel :title="__('weather.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('weather.title') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('weather.intro') }}</p>
    @includeIf('crop_alerts::partials.nav', ['at' => 'weather'])

    @if (! $on)
        <section class="card max-w-2xl"><h2 class="font-semibold">{{ __('weather.empty.off_title') }}</h2><p class="mt-1 text-sm text-gray-600">{{ __('weather.empty.off') }}</p></section>
    @else
        @if ($tabs !== [] || $district !== null)
            <nav class="mb-3 flex gap-2 overflow-x-auto pb-1" aria-label="{{ __('weather.my_place') }}">
                @if ($home !== null)<a href="{{ route('panel.weather.index') }}" class="{{ $chip($district === null && $spot?->key === $home->key) }}" @if ($district === null && $spot?->key === $home->key) aria-current="page" @endif>{{ __('weather.my_place') }}</a>@endif
                @foreach ($tabs as $key => $tab)<a href="{{ route('panel.weather.index', ['place' => $key]) }}" class="{{ $chip($district === null && $spot?->key === $key) }}" @if ($district === null && $spot?->key === $key) aria-current="page" @endif>{{ $tab['spot']->label() }}</a>@endforeach
                @if ($district !== null && $spot !== null)<span class="{{ $chip(true) }}" aria-current="page">{{ $spot->label() }}</span>@endif
            </nav>
        @endif

        @if ($spot === null)
            <section class="card mb-4 max-w-2xl">
                <h2 class="font-semibold">{{ __('weather.empty.no_place_title') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('weather.empty.no_place') }}</p>
                @if (Access::allows('core.business.profile.update'))<a href="{{ route('panel.business.edit') }}" class="btn-primary mt-3">{{ __('weather.empty.no_place_link') }}</a>@endif
            </section>
        @elseif ($forecast === null)
            <section class="card mb-4 max-w-2xl">
                <h2 class="font-semibold">{{ __('weather.empty.'.($trouble ? 'trouble' : 'waiting').'_title') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('weather.empty.'.($trouble ? 'trouble' : 'waiting'), ['place' => $spot->label()]) }}</p>
                <a href="{{ request()->fullUrl() }}" class="btn-primary mt-3">{{ __('weather.empty.again') }}</a>
            </section>
        @else
            @if ($forecast->isSample())<p class="mb-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-900">{{ __('weather.sample') }}</p>@endif
            <div class="mb-3">
                <p class="text-lg font-semibold">{{ $forecast->place }}</p>
                @if ($names !== [])<p class="text-sm text-gray-600">{{ __('weather.plots_here', ['names' => implode(', ', array_slice($names, 0, 3)).(count($names) > 3 ? ', '.__('weather.and_more', ['count' => Display::number(count($names) - 3)]) : '')]) }}</p>@endif
                @php $at = $forecast->fetched_at->timezone('Asia/Dhaka'); @endphp
                <p class="text-xs text-gray-500">{{ __('weather.fetched', ['day' => Display::date($at), 'time' => Display::digits($at->format('H:i'))]) }}@if ($forecast->stale) <span class="rounded bg-amber-100 px-1.5 py-0.5 font-medium text-amber-900">{{ __('weather.stale') }}</span>@endif</p>
                @if ($forecast->stale)<p class="mt-1 text-sm text-amber-800">{{ __('weather.stale_note') }}</p>@endif
                @if ($district === null && $spot->ofDistrict())<p class="mt-1 text-xs text-gray-500">{{ __('weather.district_note') }}</p>@endif
            </div>

            @php $warned = array_filter($forecast->days, fn ($d) => $d->warning !== null); @endphp
            @if ($warned !== [] || $forecast->alerts !== [])
                <section class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4" aria-label="{{ __('weather.warning_title') }}">
                    <h2 class="font-semibold text-red-700">{{ __('weather.warning_title') }}</h2>
                    <ul class="mt-1 space-y-1 text-sm">
                        @foreach (collect($warned)->groupBy('warning') as $same)<li><span class="font-medium">{{ $same->take(3)->map(fn ($d) => $name($d->date))->implode(', ') }}@if ($same->count() > 3), {{ __('weather.and_more', ['count' => Display::number($same->count() - 3)]) }}@endif:</span> {{ $same->first()->warningText() }}</li>@endforeach
                    </ul>
                    @if ($forecast->alerts !== [])<p class="mt-2 text-sm font-medium">{{ __('weather.official') }}</p><ul class="list-disc pl-5 text-sm" lang="en">@foreach ($forecast->alerts as $alert)<li>{{ $alert }}</li>@endforeach</ul>@endif
                </section>
            @endif

            @if ($first !== null)
                <section class="card mb-4">
                    <h2 class="text-sm font-medium text-gray-600">{{ __('weather.today') }}, {{ Display::date(CarbonImmutable::parse($today)) }}</h2>
                    <div class="mt-1 flex items-center gap-4">
                        @include('weather::partials.icon', ['code' => $first->code, 'class' => 'h-16 w-16'])
                        <div><p class="text-2xl font-semibold">{{ $first->codeLabel() }}</p><p class="text-gray-700">{{ __('weather.temperatures', ['min' => DayForecast::show($first->min), 'max' => DayForecast::show($first->max)]) }}</p></div>
                    </div>
                    <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                        <div><dt class="text-gray-500">{{ __('weather.rain_chance') }}</dt><dd class="text-lg font-semibold">{{ $show($first->rain_chance, 'percent') }}</dd></div>
                        <div><dt class="text-gray-500">{{ __('weather.rain_amount') }}</dt><dd class="text-lg font-semibold">{{ $show($first->rain_mm, 'mm') }}</dd></div>
                        <div><dt class="text-gray-500">{{ __('weather.wind') }}</dt><dd class="text-lg font-semibold">{{ $show($first->wind_kmh, 'kmh') }}</dd></div>
                        <div><dt class="text-gray-500">{{ __('weather.humidity') }}</dt><dd class="text-lg font-semibold">{{ $show($first->humidity, 'percent') }}</dd></div>
                    </dl>
                </section>
            @endif

            <section class="card mb-4">
                <h2 class="font-semibold">{{ __('weather.work.title') }}</h2>
                <p class="help">{{ __('weather.work.intro') }}</p>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach (WorkAdvice::KINDS as $kind)
                        @php $now = WorkAdvice::of($kind, $forecast->days, $today); $then = WorkAdvice::of($kind, $forecast->days, $next); @endphp
                        <li class="py-3">
                            <div class="flex flex-wrap items-center justify-between gap-2"><span class="font-medium">{{ __('weather.work.kinds.'.$kind) }}</span>@if ($now['known'])@include('weather::partials.level', ['level' => $now['level']])@endif</div>
                            <p class="text-sm text-gray-700">{{ $now['known'] ? $now['reason'] : __('weather.work.none') }}</p>
                            @if ($then['known'])<p class="mt-1 text-xs text-gray-600">{{ __('weather.tomorrow') }}: @include('weather::partials.level', ['level' => $then['level'], 'later' => true]) {{ $then['reason'] }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="card mb-4">
                <h2 class="font-semibold">{{ __('weather.next_days') }}</h2>
                <ul class="mt-1 divide-y divide-gray-100">
                    @foreach ($forecast->days as $day)
                        @continue($day->date === $today)
                        <li class="flex items-center gap-3 py-2">
                            @include('weather::partials.icon', ['code' => $day->code])
                            <div class="min-w-0 flex-1"><p class="font-medium">{{ $name($day->date) }} <span class="text-xs font-normal text-gray-500">{{ Display::date(CarbonImmutable::parse($day->date)) }}</span></p>
                                <p class="text-sm text-gray-700">{{ $day->codeLabel() }}, {{ __('weather.min_max', ['min' => DayForecast::show($day->min), 'max' => DayForecast::show($day->max)]) }}</p></div>
                            <div class="text-right text-sm"><p>{{ __('weather.rain_amount') }}: <span class="font-semibold">{{ $show($day->rain_chance, 'percent') }}</span></p><p class="text-xs text-gray-600">{{ $show($day->rain_mm, 'mm') }}</p><p class="text-xs text-gray-600">{{ __('weather.wind') }}: {{ $show($day->wind_kmh, 'kmh') }}</p></div>
                        </li>
                    @endforeach
                </ul>
            </section>

            <p class="mb-3 max-w-2xl text-sm text-gray-700">{{ __('weather.signals') }}</p>
        @endif

        @if ($past->isNotEmpty())
            <details class="card mb-4">
                <summary class="cursor-pointer font-semibold">{{ __('weather.past.title') }}</summary>
                <p class="help">{{ __('weather.past.note') }}</p>
                <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($past as $day)<li class="flex justify-between gap-3 py-1.5"><span>{{ Display::date(CarbonImmutable::parse($day->date)) }}</span><span>{{ $day->rain_mm !== null && $day->rain_mm < 0.5 ? __('weather.past.none') : $show($day->rain_mm, 'mm') }}</span></li>@endforeach</ul>
            </details>
        @endif

        <form method="GET" action="{{ route('panel.weather.index') }}" class="card mb-3 flex max-w-2xl flex-wrap items-end gap-3">
            <div class="min-w-40 flex-1"><x-form.select name="district" :label="__('weather.elsewhere.title')" :value="$district" :options="$districts" /></div>
            <button type="submit" class="btn-secondary h-10">{{ __('weather.elsewhere.show') }}</button>
            @if ($district !== null)<a href="{{ route('panel.weather.index') }}" class="btn-link py-2">{{ __('weather.elsewhere.back') }}</a>@endif
        </form>
        @if ($forecast !== null)@include('weather::partials.source', ['provider' => $forecast->provider])@endif
    @endif
</x-layouts.panel>
