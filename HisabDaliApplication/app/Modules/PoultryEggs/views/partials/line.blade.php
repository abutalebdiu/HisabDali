{{-- M57.04 Eggs of 100 birds over the last days, drawn by the server; the same in words for who cannot see it. Needs $line (EggSheet::line). Added by hand (batch 35). --}}
@php
    use App\Support\Display;
    $known = array_filter($line, fn (array $d) => $d['share'] !== null); $n = count($line); $top = max(100, ...array_column($known, 'share'), ...[0]);
    $at = []; foreach ($known as $i => $d) { $at[] = round(4 + 312 * $i / max(1, $n - 1), 1).','.round(46 - 42 * $d['share'] / $top, 1); }
@endphp
@if (count($known) > 1)
    <figure class="mt-2"><figcaption class="text-xs text-gray-500">{{ __('poultry_eggs.line', ['n' => Display::number($n)]) }}</figcaption>
        <svg viewBox="0 0 320 50" class="h-12 w-full max-w-sm text-emerald-600" role="img" preserveAspectRatio="none" aria-label="{{ __('poultry_eggs.line_said', ['n' => Display::number($n), 'low' => Display::quantity(min(array_column($known, 'share'))), 'high' => Display::quantity(max(array_column($known, 'share')))]) }}">
            <line x1="4" y1="47" x2="316" y2="47" stroke="#d1d5db" stroke-width="1" vector-effect="non-scaling-stroke" /><polyline points="{{ implode(' ', $at) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
        </svg>
    </figure>
@endif
