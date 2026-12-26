{{-- M57.02 The book of one flock by day. Needs $batch, $rows, $cut, $formats, $mayWrite, $firstDay. Added by hand (batch 35). --}}
@php
    use App\Support\Display; use App\Modules\PoultryFlocks\Support\Flocks;
    $w = fn (string $k, array $v = []) => __('poultry_daily.'.$k, $v);
    // A small line of the weights, oldest first.
    $points = array_values(array_map(fn ($r) => ['day' => $r['day'], 'kg' => $r['weight']], array_filter(array_reverse($rows), fn ($r) => $r['weight'] !== null))); $top = $points === [] ? 0 : max(array_column($points, 'kg')); $last = count($points) - 1;
@endphp
<x-layouts.panel :title="$w('table.title')">
    <a href="{{ route('panel.poultry_flocks.show', $batch) }}" class="btn-link !px-0">← {{ Flocks::name($batch) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $w('table.title') }}</h1>
    <p class="mb-2 text-sm text-gray-600">{{ Flocks::name($batch) }}</p>
    @include('livestock_books::partials.formats', ['formats' => $formats, 'url' => fn (string $f) => route('panel.poultry_daily.show', ['batch' => $batch, 'export' => $f])])
    @if ($batch->isRunning())<p class="mb-3 text-sm"><a href="{{ route('panel.poultry_daily.blank', $batch) }}" target="_blank" rel="noopener" class="underline">{{ $w('blank.button') }}</a></p>@endif
    @if ($last > 0 && $top > 0)
        <figure class="card mb-4 max-w-2xl"><figcaption class="text-sm font-semibold">{{ $w('table.weights') }}</figcaption>
            <svg viewBox="0 0 320 90" class="mt-2 h-28 w-full text-emerald-700" role="img" aria-label="{{ $w('table.weights') }}"><polyline fill="none" stroke="currentColor" stroke-width="2" points="{{ implode(' ', array_map(fn ($i, $p) => round(8 + 304 * $i / $last, 1).','.round(82 - 72 * $p['kg'] / $top, 1), array_keys($points), $points)) }}" />@foreach ($points as $i => $p)<circle cx="{{ round(8 + 304 * $i / $last, 1) }}" cy="{{ round(82 - 72 * $p['kg'] / $top, 1) }}" r="2.5" fill="currentColor"><title>{{ Display::date(\Carbon\CarbonImmutable::parse($p['day'])) }}: {{ Display::quantity($p['kg']) }}</title></circle>@endforeach</svg>
            <p class="flex justify-between text-xs text-gray-600"><span>{{ __('livestock.now.kg', ['n' => Display::quantity($points[0]['kg'])]) }}</span><span>{{ __('livestock.now.kg', ['n' => Display::quantity($points[$last]['kg'])]) }}</span></p></figure>
    @endif
    @if ($rows === [])<p class="card max-w-2xl text-gray-600">{{ $w('table.none') }}</p>
    @else
        @if ($cut)<p class="mb-2 text-sm text-gray-600">{{ $w('table.last', ['n' => Display::number($cut)]) }} <a href="{{ route('panel.poultry_daily.show', ['batch' => $batch, 'all' => 1]) }}" class="underline">{{ $w('table.all') }}</a></p>@endif
        <div class="card !p-0">@include('poultry_daily::partials.rows', ['rows' => $rows, 'write' => $mayWrite ? $firstDay : null])</div>
    @endif
</x-layouts.panel>
