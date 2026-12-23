{{-- M40.02 Km for one litre, round by round, as a line drawn here (no javascript); the same numbers stand in the table under it. Needs $points (rounds, oldest first), $tank, $level (the figure set or usual, or null). Added by hand (batch 25). --}}
@php
    use App\Modules\FuelLogs\Support\FuelSettings; use App\Support\Display; use Illuminate\Support\Carbon;
    $n = count($points); $values = array_column($points, 'per'); $all = $level === null ? $values : [...$values, $level];
    $low = max(0, min($all) * 0.9); $high = max($all) * 1.05; $span = max(0.001, $high - $low);
    $x = fn (int $i) => round(40 + ($n === 1 ? 0 : $i * 270 / ($n - 1)), 1); $y = fn (float $v) => round(110 - ($v - $low) / $span * 95, 1);
    $line = implode(' ', array_map(fn (int $i, float $v) => $x($i).','.$y($v), array_keys($values), $values));
@endphp
<svg viewBox="0 0 320 135" class="mt-2 w-full max-w-xl" role="img" aria-label="{{ __('fuel_logs.chart', ['from' => FuelSettings::per(min($values), $tank), 'to' => FuelSettings::per(max($values), $tank), 'count' => Display::number($n)]) }}">
    @foreach ([$low, $high] as $v)<line x1="40" x2="310" y1="{{ $y($v) }}" y2="{{ $y($v) }}" stroke="#e5e7eb" /><text x="35" y="{{ $y($v) + 3 }}" text-anchor="end" font-size="9" fill="#6b7280">{{ Display::quantity(round($v, 1)) }}</text>@endforeach
    @if ($level !== null)<line x1="40" x2="310" y1="{{ $y($level) }}" y2="{{ $y($level) }}" stroke="#d97706" stroke-dasharray="4 3" /><text x="310" y="{{ $y($level) - 3 }}" text-anchor="end" font-size="9" fill="#b45309">{{ Display::quantity(round($level, 1)) }}</text>@endif
    <polyline points="{{ $line }}" fill="none" stroke="#047857" stroke-width="2" />
    @foreach ($values as $i => $v)<circle cx="{{ $x($i) }}" cy="{{ $y($v) }}" r="3" fill="#047857"><title>{{ Display::date(Carbon::parse($points[$i]['to'])) }}: {{ FuelSettings::per($v, $tank) }}</title></circle>@endforeach
    <text x="40" y="130" font-size="9" fill="#6b7280">{{ Display::date(Carbon::parse($points[0]['to'])) }}</text>@if ($n > 1)<text x="310" y="130" text-anchor="end" font-size="9" fill="#6b7280">{{ Display::date(Carbon::parse($points[$n - 1]['to'])) }}</text>@endif
</svg>
