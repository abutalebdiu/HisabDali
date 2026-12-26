{{--
    M57.02 Deaths: writing them with a cause, by flock, by cause and by date.
    Added by hand (batch 35). Needs $flocks, $names, $chosen, $sums, $records,
    $causes, $period, $running, $many, $mayWrite, $formats, $today, $formKey.
--}}
@php
    use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('poultry_daily.deaths.'.$k, $v); $f = fn (string $k) => __('poultry_daily.fields.'.$k); $n = fn ($v) => Display::number($v);
    $keep = $chosen ? ['batch' => (string) $chosen->getKey()] : []; $here = route('panel.poultry_deaths.index');
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    @include('poultry_flocks::partials.nav', ['at' => 'deaths'])
    @foreach ($many as $m)<p class="mb-3 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">{{ $w('many', ['who' => $m['who'], 'text' => __('poultry_flocks.many_dead', ['day' => Display::date(CarbonImmutable::parse($m['day'])), 'of' => $n($m['of']), 'dead' => $n($m['dead'])])]) }}</p>@endforeach

    @if ($mayWrite && $running !== [])
        <details class="card mb-4 max-w-2xl" @if ($errors->any()) open @endif><summary class="cursor-pointer font-semibold">+ {{ $w('write') }}</summary>
            <form method="POST" action="{{ route('panel.poultry_deaths.store') }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
                @foreach (['form_key', 'form', 'kind'] as $bag)@error($bag)<p class="error sm:col-span-2" role="alert">{{ $message }}</p>@enderror @endforeach
                <x-form.select name="batch" :label="$f('batch')" :options="$running" :value="$chosen?->getKey() ?? (count($running) === 1 ? array_key_first($running) : null)" required />
                <x-form.date name="done_on" :label="$f('done_on')" :value="$today" :max="$today" required />
                <x-form.number name="heads" :label="$f('heads')" :decimals="0" required />
                <x-form.text name="cause" :label="$f('cause')" maxlength="200" list="causes" />
                <datalist id="causes">@foreach ((array) $w('guess') as $word)<option value="{{ $word }}"></option>@endforeach</datalist>
                <x-form.checkbox name="lost" :label="$w('lost_help')" />
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ $w('save') }}</button></div>
            </form></details>
    @endif

    @if ($sums !== [])
        <section class="card mb-4 max-w-3xl !p-0" aria-labelledby="by-flock"><h2 id="by-flock" class="px-4 pt-3 font-semibold">{{ $w('by_flock') }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($flocks as $b)@php $s = $sums[(string) $b->getKey()]; @endphp<li class="px-4 py-3"><a href="{{ $here.'?'.http_build_query(['batch' => (string) $b->getKey()] + $period->query()) }}" class="font-medium text-emerald-800">{{ $names[(string) $b->getKey()] }}</a><span class="block text-sm text-gray-600">{{ $w('dead_of', ['in' => $n($s['in']), 'dead' => $n($s['dead']), 'pct' => Display::digits($s['pct'])]) }}@if ($b->isRunning()) · {{ $w('week', ['n' => $n($s['week'])]) }}@endif</span></li>@endforeach</ul></section>
    @endif

    @if ($chosen)<p class="mb-2 text-sm"><strong>{{ $names[(string) $chosen->getKey()] }}</strong> · <a href="{{ $here.'?'.http_build_query($period->query()) }}" class="underline">{{ $w('all_flocks') }}</a></p>@endif
    @include('poultry_daily::partials.period', ['url' => $here, 'keep' => $keep])
    @include('livestock_books::partials.formats', ['formats' => $formats, 'url' => fn (string $x) => $here.'?'.http_build_query($keep + $period->query() + ['export' => $x])])
    @if ($records->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('none') }}</p>
    @else
        <div class="max-w-3xl space-y-4">
            <section class="card" aria-labelledby="by-cause"><h2 id="by-cause" class="font-semibold">{{ $w('causes') }}</h2><ul class="mt-1 text-sm">@foreach ($causes as $cause => $dead)<li class="flex justify-between gap-3 py-1"><span>{{ $cause === '' ? $w('no_cause') : $cause }}</span><strong>{{ $n($dead) }}</strong></li>@endforeach</ul></section>
            <section class="card !p-0" aria-labelledby="by-day"><h2 id="by-day" class="px-4 pt-3 font-semibold">{{ $w('list') }} <span class="text-sm font-normal text-gray-600">({{ $w('sum', ['n' => $n(-$records->sum('heads'))]) }})</span></h2>
                <ul class="divide-y divide-gray-100 text-sm">@foreach ($records as $r)<li><a href="{{ route('panel.livestock.records.show', $r) }}" class="flex items-start justify-between gap-3 px-4 py-3"><span><strong>{{ Display::date($r->done_on) }}</strong><span class="block text-gray-600">{{ implode(' · ', array_filter([$chosen ? null : $names[(string) $r->livestock_batch_id], $r->why === 'lost' ? $w('lost') : null, $r->detail('cause'), $r->creator?->name ? $w('by', ['name' => $r->creator->name]) : null])) }}</span></span><strong class="text-base">{{ __('poultry_flocks.now.n', ['n' => $n(-$r->heads)]) }}</strong></a></li>@endforeach</ul></section>
        </div>
    @endif
    <p class="help mt-4 max-w-2xl">{{ $w('bury') }}</p>
</x-layouts.panel>
