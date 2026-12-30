{{-- M85.03 Sample weights by pond: the last, the growth, what may lie in the water, and writing one. Needs $cycles, $chosen, $running, $weights, $water, $records, $mayWrite, $today, $formKey. Added by hand (batch 47). --}}
@php
    use App\Modules\FishDaily\Support\Ponds; use App\Modules\FishDaily\Support\Weighings; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('fish_daily.weights.'.$k, $v); $f = fn (string $k) => __('fish_daily.fields.'.$k); $day = fn (string $d) => Display::date(CarbonImmutable::parse($d));
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    @include('fish_daily::partials.nav', ['at' => 'weights'])
    @if ($running->isEmpty() && $chosen === null)<p class="card max-w-2xl text-gray-600">{{ __('fish_daily.together.none') }}</p>@endif
    @if ($mayWrite && $running->isNotEmpty())
        <form method="POST" action="{{ route('panel.fish_daily.weights.store') }}" class="card mb-4 grid max-w-2xl gap-3 sm:grid-cols-2" novalidate>@csrf
            <h2 class="font-semibold sm:col-span-2">{{ $w('write') }}</h2>
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @foreach (['form_key', 'form', 'kind'] as $bagName)@error($bagName)<p class="error sm:col-span-2" role="alert">{{ $message }}</p>@enderror @endforeach
            @include('fish_daily::partials.fish', ['cycles' => $running, 'chosen' => $chosen?->isRunning() ? (string) $chosen->getKey() : null])
            <x-form.number name="pieces" :label="$f('pieces')" :decimals="0" class="text-lg" required />
            <div class="grid grid-cols-[1fr_auto] items-end gap-2"><x-form.number name="kilos" :label="$f('kilos')" :decimals="3" class="text-lg" required /><x-form.select name="in" :label="$f('in')" :options="(array) $w('units')" value="kg" /></div>
            <x-form.date name="done_on" :label="$f('done_on')" :value="$today" :max="$today" required />
            <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ $w('save') }}</button></div>
        </form>
    @endif
    @if ($chosen)<p class="mb-2 text-sm"><a href="{{ route('panel.fish_daily.weights') }}" class="underline">← {{ $w('all') }}</a></p>@endif
    <div class="grid max-w-4xl gap-4 lg:grid-cols-2">
        @foreach ($cycles as $b)
            @php $id = (string) $b->getKey(); $mine = $weights[$id] ?? []; @endphp
            <section class="card"><h2 class="font-semibold">{{ Ponds::name($b) }}</h2>
                @if ($water[$id] ?? null)<p class="mt-1 text-sm">{{ $w('water', ['n' => Display::quantity(round($water[$id], 1))]) }}</p>@endif
                @forelse ($mine as $k)
                    @php $kg = array_column($k['points'], 'kg'); $lastAt = count($kg) - 1; $top = max($kg) ?: 1; @endphp
                    <div class="mt-3 border-t border-gray-100 pt-3 text-sm"><p>@if ($k['kind'] !== '')<strong>{{ $k['kind'] }}:</strong> @elseif (count($mine) > 1)<strong>{{ $w('all_kinds') }}:</strong> @endif {{ $w('last', ['one' => Weighings::text($k['last']['kg']), 'day' => $day($k['last']['day'])]) }}</p>
                        @if ($g = $k['growth'])<p class="text-gray-600">{{ abs($g['grams']) < 0.005 ? $w('same') : $w($g['grams'] > 0 ? 'growth' : 'less', ['n' => Display::quantity(round(abs($g['grams']), 2)), 'day' => $day($g['since']), 'days' => Display::number($g['days'])]) }}</p>@endif
                        @if ($lastAt > 0)<svg viewBox="0 0 320 70" class="mt-2 h-20 w-full text-emerald-700" role="img" aria-label="{{ $w('line') }}: {{ Weighings::text($kg[0]) }}, {{ Weighings::text($kg[$lastAt]) }}"><polyline fill="none" stroke="currentColor" stroke-width="2" points="{{ implode(' ', array_map(fn ($i, $v) => round(8 + 304 * $i / $lastAt, 1).','.round(64 - 56 * $v / $top, 1), array_keys($kg), $kg)) }}" /></svg><p class="flex justify-between text-xs text-gray-600"><span>{{ Weighings::text($kg[0]) }}</span><span>{{ Weighings::text($kg[$lastAt]) }}</span></p>@endif
                    </div>
                @empty<p class="mt-2 text-sm text-gray-600">{{ $w('none') }}</p>@endforelse
                @if (! $chosen && $mine !== [])<p class="mt-2 text-sm"><a href="{{ route('panel.fish_daily.weights', ['batch' => $id]) }}" class="underline">{{ $w('more') }}</a></p>@endif
            </section>
        @endforeach
    </div>
    @if ($records->isNotEmpty())
        <section class="card mt-4 max-w-3xl !p-0" aria-labelledby="weights-list"><h2 id="weights-list" class="px-4 pt-3 font-semibold">{{ $w('list') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($records as $r)<li><a href="{{ route('panel.livestock.records.show', $r) }}" class="flex justify-between gap-3 px-4 py-3"><span>{{ Display::date($r->done_on) }}<span class="block text-gray-600">{{ implode(' · ', array_filter([$r->unitRow->asset->name, $r->batchKind?->name, $r->detail('sample') ? $w('sample', ['n' => Display::number($r->detail('sample'))]) : null])) }}</span></span><strong>{{ Weighings::text($r->qty) }}</strong></a></li>@endforeach</ul></section>
    @endif
</x-layouts.panel>
