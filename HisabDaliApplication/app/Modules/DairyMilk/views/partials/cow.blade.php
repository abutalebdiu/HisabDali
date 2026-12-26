{{-- M58.02 On the page of a cow: today, yesterday, her own average and the line of the last days. Needs $cow. Added by hand (batch 35). --}}
@php
    use App\Modules\DairyCows\Support\Cows; use App\Modules\DairyCows\Support\DairySettings; use App\Modules\DairyMilk\Support\MilkFigures; use App\Support\Access\CurrentBusiness; use App\Support\Display; use Carbon\CarbonImmutable;
    $line = $cow->sex === 'male' ? [] : MilkFigures::curve(CurrentBusiness::get(), (string) $cow->getKey()); $had = array_values(array_filter($line, fn ($p) => $p['litre'] !== null)); $l = fn (?float $v) => $v === null ? '–' : __('dairy_milk.litre', ['n' => Display::quantity($v)]);
@endphp
@if ($had !== [] || Cows::group($cow) === 'milking')
    <section class="card mb-4" aria-labelledby="milk-line"><h2 id="milk-line" class="font-semibold">{{ __('dairy_milk.curve.title', ['n' => Display::number((int) DairySettings::get('curve_days'))]) }}</h2>
        @if ($had === [])<p class="mt-1 text-sm text-gray-600">{{ __('dairy_milk.curve.none') }}</p>
        @else
            @php
                $today = CarbonImmutable::now('Asia/Dhaka')->toDateString(); $from = CarbonImmutable::parse($today)->subDays((int) DairySettings::get('own_days'))->toDateString(); $week = array_column(array_filter($had, fn ($p) => $p['day'] >= $from && $p['day'] < $today), 'litre');
                $all = array_column($had, 'litre'); $low = min($all); $high = max($all); $range = max($high - $low, 0.001); $n = max(1, count($line) - 1); $parts = [[]];
                foreach ($line as $i => $p) { if ($p['litre'] === null) { $parts[] = []; continue; } $parts[array_key_last($parts)][] = round(8 + 304 * $i / $n, 1).','.round(92 - 80 * ($p['litre'] - $low) / $range, 1); }
            @endphp
            <p class="mt-1 text-sm">@if ($week !== []){{ __('dairy_milk.curve.average') }}: <strong>{{ $l(round(array_sum($week) / count($week), 1)) }}</strong> · @endif{{ __('dairy_milk.curve.most') }}: {{ $l($high) }}</p>
            @if (count($had) > 1)<svg viewBox="0 0 320 100" class="mt-2 h-32 w-full max-w-xl text-emerald-600" role="img" aria-label="{{ __('dairy_milk.curve.line', ['low' => Display::quantity($low), 'high' => Display::quantity($high)]) }}" preserveAspectRatio="none"><line x1="8" y1="96" x2="312" y2="96" stroke="#d1d5db" stroke-width="1" vector-effect="non-scaling-stroke" />
                @foreach ($parts as $points)@if (count($points) > 1)<polyline points="{{ implode(' ', $points) }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" vector-effect="non-scaling-stroke" />@elseif ($points !== [])@php [$x, $y] = explode(',', $points[0]); @endphp<line x1="{{ $x - 1 }}" y1="{{ $y }}" x2="{{ $x + 1 }}" y2="{{ $y }}" stroke="currentColor" stroke-width="3" vector-effect="non-scaling-stroke" />@endif @endforeach</svg>
                <p class="flex max-w-xl justify-between text-xs text-gray-600"><span>{{ Display::date(CarbonImmutable::parse($line[0]['day'])) }}</span><span>{{ Display::date(CarbonImmutable::parse($line[count($line) - 1]['day'])) }}</span></p>@endif
        @endif
    </section>
@endif
