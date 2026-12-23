{{-- M30.02 The weight over the days: a line drawn by the server, and the same as a table. Needs $weights (one list of UnitFigures::weights); $of names the kind of fish. Added by hand (batch 25). --}}
@php
    use App\Support\Display; use Carbon\CarbonImmutable;
    $kg = array_column($weights, 'kg'); $of ??= ''; $lineId = 'growth-'.substr(md5($of), 0, 6);
@endphp
@if (count($weights) > 0)
    <section class="card mb-4" aria-labelledby="{{ $lineId }}">
        <h2 id="{{ $lineId }}" class="font-semibold">{{ __('livestock.growth') }}@if ($of !== ''): {{ $of }}@endif</h2>
        @if (count($weights) > 1)
            @php
                $first = CarbonImmutable::parse($weights[0]['day']); $last = CarbonImmutable::parse($weights[count($weights) - 1]['day']);
                $span = max(1, (int) $first->diffInDays($last)); $low = min($kg); $high = max($kg); $range = max($high - $low, 0.001);
                $at = array_map(fn (array $w) => [round(8 + 304 * (int) $first->diffInDays(CarbonImmutable::parse($w['day'])) / $span, 1), round(92 - 80 * ($w['kg'] - $low) / $range, 1)], $weights);
            @endphp
            <svg viewBox="0 0 320 100" class="mt-2 h-32 w-full max-w-xl text-emerald-600" role="img" aria-label="{{ __('livestock.growth_line', ['from' => Display::quantity($kg[0]), 'to' => Display::quantity($kg[count($kg) - 1])]) }}" preserveAspectRatio="none">
                <line x1="8" y1="96" x2="312" y2="96" stroke="#d1d5db" stroke-width="1" vector-effect="non-scaling-stroke" />
                <polyline points="{{ implode(' ', array_map(fn ($p) => $p[0].','.$p[1], $at)) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
            </svg>
        @endif
        <table class="mt-2 text-sm">
            <thead class="sr-only"><tr><th>{{ __('livestock.fields.done_on') }}</th><th>{{ __('livestock.records.weight') }}</th></tr></thead>
            <tbody>@foreach (array_slice(array_reverse($weights), 0, 6) as $w)<tr><td class="py-0.5 pr-6 text-gray-600">{{ Display::date(CarbonImmutable::parse($w['day'])) }}</td><td class="text-right font-medium">{{ __('livestock.now.kg', ['n' => Display::quantity($w['kg'])]) }}</td></tr>@endforeach</tbody>
        </table>
    </section>
@endif
