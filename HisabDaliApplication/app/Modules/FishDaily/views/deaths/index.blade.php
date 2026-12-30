{{-- M85.03 Fish that died: writing it with a reason, by pond, by reason and by date. Needs $cycles, $names, $chosen, $sums, $records, $causes, $period, $running, $many, $mayWrite, $today, $formKey. The way of M57.02. Added by hand (batch 47). --}}
@php
    use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('fish_daily.deaths.'.$k, $v); $f = fn (string $k) => __('fish_daily.fields.'.$k); $n = fn ($v) => Display::number($v);
    $keep = $chosen ? ['batch' => (string) $chosen->getKey()] : []; $here = route('panel.fish_daily.deaths');
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    @include('fish_daily::partials.nav', ['at' => 'deaths'])
    @foreach ($many as $m)<div class="mb-3 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert"><strong>{{ $names[(string) $m['batch']->getKey()] }}</strong>: {{ __('livestock.many_deaths_fish', ['day' => Display::date(CarbonImmutable::parse($m['day'])), 'of' => $n($m['of']), 'dead' => $n($m['dead'])]) }} @if (Route::has('panel.fish_cycles.show')){{ $w('mass') }} <a href="{{ route('panel.fish_cycles.show', $m['batch']) }}" class="underline">{{ __('fish_daily.open') }}</a>@endif</div>@endforeach

    @if ($mayWrite && $running->isNotEmpty())
        <details class="card mb-4 max-w-2xl" @if ($errors->any()) open @endif><summary class="cursor-pointer font-semibold">+ {{ $w('write') }}</summary>
            <form method="POST" action="{{ route('panel.fish_daily.deaths.store') }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
                @foreach (['form_key', 'form', 'kind'] as $bagName)@error($bagName)<p class="error sm:col-span-2" role="alert">{{ $message }}</p>@enderror @endforeach
                @include('fish_daily::partials.fish', ['cycles' => $running, 'chosen' => $chosen?->isRunning() ? (string) $chosen->getKey() : null])
                <x-form.date name="done_on" :label="$f('done_on')" :value="$today" :max="$today" required />
                <x-form.number name="heads" :label="$f('heads')" :decimals="0" class="text-lg" required />
                <x-form.text name="cause" :label="$f('cause')" maxlength="200" list="causes" />
                <datalist id="causes">@foreach ((array) $w('guess') as $word)<option value="{{ $word }}"></option>@endforeach</datalist>
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ $w('save') }}</button></div>
            </form></details>
    @endif

    @if ($sums !== [])
        <section class="card mb-4 max-w-3xl !p-0" aria-labelledby="by-pond"><h2 id="by-pond" class="px-4 pt-3 font-semibold">{{ $w('by_pond') }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($cycles as $b)@php $s = $sums[(string) $b->getKey()]; @endphp<li class="px-4 py-3"><a href="{{ $here.'?'.http_build_query(['batch' => (string) $b->getKey()] + $period->query()) }}" class="font-medium text-emerald-800">{{ $names[(string) $b->getKey()] }}</a><span class="block text-sm text-gray-600">{{ $w('dead_of', ['in' => $n($s['in']), 'dead' => $n($s['dead']), 'pct' => Display::digits($s['pct'])]) }}@if ($b->isRunning()) · {{ $w('week', ['n' => $n($s['week'])]) }}@endif</span></li>@endforeach</ul></section>
    @endif

    @if ($chosen)<p class="mb-2 text-sm"><a href="{{ $here.'?'.http_build_query($period->query()) }}" class="underline">← {{ $w('all') }}</a></p>@endif
    @include('poultry_daily::partials.period', ['url' => $here, 'keep' => $keep])
    @if ($records->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('none') }}</p>
    @else
        <div class="max-w-3xl space-y-4">
            <section class="card" aria-labelledby="by-cause"><h2 id="by-cause" class="font-semibold">{{ $w('causes') }}</h2><ul class="mt-1 text-sm">@foreach ($causes as $cause => $dead)<li class="flex justify-between gap-3 py-1"><span>{{ $cause === '' ? $w('no_cause') : $cause }}</span><strong>{{ $n($dead) }}</strong></li>@endforeach</ul></section>
            <section class="card !p-0" aria-labelledby="by-day"><h2 id="by-day" class="px-4 pt-3 font-semibold">{{ $w('list') }} <span class="text-sm font-normal text-gray-600">({{ $w('sum', ['n' => $n(-$records->sum('heads'))]) }})</span></h2>
                <ul class="divide-y divide-gray-100 text-sm">@foreach ($records as $r)<li><a href="{{ route('panel.livestock.records.show', $r) }}" class="flex items-start justify-between gap-3 px-4 py-3"><span><strong>{{ Display::date($r->done_on) }}</strong><span class="block text-gray-600">{{ implode(' · ', array_filter([$chosen ? null : $names[(string) $r->livestock_batch_id], $r->batchKind?->name, $r->detail('cause'), $r->creator?->name ? $w('by', ['name' => $r->creator->name]) : null])) }}</span></span><strong class="text-base">{{ $w('n', ['n' => $n(-$r->heads)]) }}</strong></a></li>@endforeach</ul></section>
        </div>
    @endif
    <p class="help mt-4 max-w-2xl">{{ $w('office') }}</p>
</x-layouts.panel>
