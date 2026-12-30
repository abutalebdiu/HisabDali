{{-- M85.06 Cost, feed for a kilo and profit of one cycle. Needs $c (one of FarmProfit::$cycles), $cells and $costs (ProfitPapers), $price, $asked, $if, $mayCount, $formats. Added by hand (batch 48). --}}
@php
    use App\Modules\FishProfit\Support\ProfitPapers; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('fish_profit.'.$k, $v); $kg = fn (float $v) => ProfitPapers::kg($v); $left = $c['profit']; $word = $left >= 0 ? 'kept' : ($c['running'] ? 'spent' : 'short'); $extras = array_filter($c['extras']);
    $from = [['fed', $c['kg']['fed'], ''], ['caught', $c['kg']['caught'], '+'], ['water', $c['kg']['water'] ?? 0, '+'], ['out', $c['kg']['out'], '+'], ['stocked', $c['kg']['stocked'], '−'], ['in', $c['kg']['in'], '−']];
@endphp
<x-layouts.panel :title="$w('title').': '.$c['name']">
    <a href="{{ route('panel.fish_profit.index') }}" class="btn-link !px-0">← {{ $w('back') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $c['name'] }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ ProfitPapers::day($c['from']) }} · {{ $cells['days'] }} · {{ $w('cells.stocked') }} {{ $cells['stocked'] }}</p>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @if ($c['kg']['sent'] > 0)<p class="mb-3 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">{{ $w('sent', ['kg' => $kg($c['kg']['sent'])]) }} @allowed('agri.livestock.money.create')<a href="{{ route('panel.fish_sales.index') }}" class="underline">{{ $w('write_slip') }}</a>@endallowed</p>@endif

    <dl class="mb-2 grid max-w-3xl grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        @foreach (['cost', 'income'] as $k)<div class="card !p-3"><dt class="text-gray-600">{{ $w('cells.'.$k) }}</dt><dd class="text-base font-semibold sm:text-lg">{{ $cells[$k] }}</dd></div>@endforeach
        <div class="card !p-3"><dt class="text-gray-600">{{ $w($word) }}</dt><dd class="text-base font-semibold sm:text-lg">{{ Money::show(abs($left)) }}</dd></div>
        @if ($cells['per_kg'] !== null)<div class="card !p-3"><dt class="text-gray-600">{{ $w('cells.per_kg') }}</dt><dd class="text-base font-semibold sm:text-lg">{{ $cells['per_kg'] }}</dd></div>@endif
    </dl>
    @if ($c['running'])<p class="mb-3 max-w-3xl text-sm text-amber-900">{{ $w('running_note') }}</p>@endif

    <div class="grid max-w-3xl items-start gap-4 md:grid-cols-2">
        <section class="card text-sm" aria-label="{{ $w('costs') }}"><h2 class="font-semibold">{{ $w('costs') }}</h2>
            @if ($costs === [])<p class="mt-1 text-gray-600">{{ $w('none_cost') }}</p>@else
            <dl class="mt-1 divide-y divide-gray-100">
                @foreach ($c['parts'] as $part => $paisa)@if ($paisa !== 0)<div class="flex justify-between gap-3 py-2"><dt>{{ $w('parts.'.$part) }}</dt><dd class="whitespace-nowrap">{{ Money::signed($paisa) }}</dd></div>
                    @if ($part === 'other')@foreach ($c['named'] as $o)<div class="flex justify-between gap-3 py-1 pl-4 text-xs text-gray-600"><dt>{{ $o['name'] }}</dt><dd>{{ Money::signed($o['paisa']) }}</dd></div>@endforeach @endif
                    @if ($part === 'sell')@foreach ($c['off'] as $o => $off)@if ($off > 0)<div class="flex justify-between gap-3 py-1 pl-4 text-xs text-gray-600"><dt>{{ $w('off.'.$o) }}</dt><dd>{{ Money::signed($off) }}</dd></div>@endif @endforeach @endif @endif @endforeach
                @foreach ($extras as $line => $e)@if ($e['on'] && $e['paisa'] !== 0)<div class="flex justify-between gap-3 py-2"><dt>{{ $w('extras.'.$line) }}</dt><dd class="whitespace-nowrap">{{ Money::signed($e['paisa']) }}</dd></div>@endif @endforeach
                @foreach (['in' => 1, 'out' => -1] as $side => $sign)@foreach ($c['moves'][$side] as $m)<div class="py-2"><div class="flex justify-between gap-3"><dt><a href="{{ route('panel.fish_profit.show', $m['other']) }}" class="underline">{{ $w('move.'.$side, ['from' => $m['name'], 'to' => $m['name']]) }}</a></dt><dd class="whitespace-nowrap">{{ Money::signed($sign * $m['paisa']) }}</dd></div>
                    <p class="mt-1 text-xs text-gray-600">{{ $w('move.'.$m['by'], ['day' => ProfitPapers::day($m['day']), 'n' => Display::quantity($m['heads']), 'cost' => Money::show($m['cost']), 'part' => $m['by'] === 'kg' ? $kg($m['part'] / 1000) : $w('said.pieces', ['n' => Display::quantity($m['part'])]), 'whole' => $m['by'] === 'kg' ? $kg($m['whole'] / 1000) : $w('said.pieces', ['n' => Display::quantity($m['whole'])])]) }}</p></div>@endforeach @endforeach
                <div class="flex justify-between gap-3 py-2 font-semibold"><dt>{{ $w('cells.cost') }}</dt><dd class="whitespace-nowrap">{{ $cells['cost'] }}</dd></div>
            </dl>@if ($c['moves']['in'] !== [] || $c['moves']['out'] !== [])<p class="help">{{ $w('move.rule') }}</p>@endif @endif
        </section>

        <div class="space-y-4">
            @if ($c['income'] !== 0)<section class="card text-sm" aria-label="{{ $w('income.title') }}"><h2 class="font-semibold">{{ $w('income.title') }}</h2><dl class="mt-1 divide-y divide-gray-100">@foreach (['fish', 'rest'] as $k)@if ($c[$k] !== 0)<div class="flex justify-between gap-3 py-2"><dt>{{ $w('income.'.$k) }}</dt><dd class="whitespace-nowrap">{{ Money::signed($c[$k]) }}</dd></div>@endif @endforeach</dl><p class="help">{{ $w('income.note') }}</p></section>@endif

            <section class="card text-sm" aria-label="{{ $w('feed') }}"><h2 class="font-semibold">{{ $w('feed') }}</h2>
                @if ($c['fcr'] !== null)
                    <p class="mt-1 text-lg font-semibold">{{ $cells['fcr'] }}</p><p class="text-gray-600">{{ $w('fcr_said', ['n' => $cells['fcr']]) }}</p>
                    <dl class="mt-2 divide-y divide-gray-100">@foreach ($from as [$k, $v, $sign])@if ($v > 0)<div class="flex justify-between gap-3 py-1"><dt>{{ $w('fcr_from.'.$k) }}</dt><dd class="whitespace-nowrap">{{ trim($sign.' '.$kg($v)) }}</dd></div>@endif @endforeach<div class="flex justify-between gap-3 py-1 font-medium"><dt>{{ $w('fcr_from.growth') }}</dt><dd>{{ $kg($c['kg']['growth']) }}</dd></div></dl>
                    <p class="help">{{ $w('fcr_dead') }} @if ($c['running'] && $c['kg']['water'] > 0 && $c['kg']['weighed_on']){{ $w('weighed', ['day' => ProfitPapers::day($c['kg']['weighed_on'])]) }}@endif @if ($c['stocked']['fry_unknown'] > 0){{ $w('fry_unknown', ['n' => Display::quantity($c['stocked']['fry_unknown'])]) }}@endif</p>
                @else<p class="mt-1 text-gray-700">{{ $w('need.'.$c['need']) }}</p>@if ($c['running'])@allowed('agri.livestock.record.create')<p class="mt-2"><a href="{{ route($c['need'] === 'water' ? 'panel.fish_daily.weights' : 'panel.fish_daily.index') }}" class="btn-link !px-0">{{ $w($c['need'] === 'water' ? 'to_weights' : 'to_daily') }}</a></p>@endallowed @endif @endif
            </section>

            <section class="card text-sm" aria-label="{{ $w('kilo') }}"><h2 class="font-semibold">{{ $w('kilo') }}</h2>
                <dl class="mt-1 divide-y divide-gray-100">@foreach (['caught', 'water', 'per_kg', 'price', 'left_kg', 'left_decimal'] as $k)@if ($cells[$k] !== null)<div class="flex justify-between gap-3 py-2"><dt>{{ $w('cells.'.$k) }}</dt><dd class="whitespace-nowrap font-medium">{{ $cells[$k] }}</dd></div>@endif @endforeach @if ($c['left_day'] !== null)<div class="flex justify-between gap-3 py-2"><dt>{{ $w('cells.left_day') }}</dt><dd class="whitespace-nowrap font-medium">{{ Money::signed($c['left_day']) }}</dd></div>@endif</dl>
                <ul class="mt-1 space-y-1 text-xs text-gray-600">
                    @if ($c['per_kg'] !== null)<li>{{ $w('per_kg_from', ['cost' => Money::show($c['cost']), 'kg' => $kg($c['kg']['caught'] + ($c['kg']['water'] ?? 0))]) }} {{ $c['running'] ? $w('per_kg_running') : '' }}</li>@elseif ($c['per_kg_need'] !== null && $c['per_kg_need'] !== $c['need'])<li>{{ $w('need.'.$c['per_kg_need']) }}</li>@endif
                    @if ($c['price'] !== null)<li>{{ $w('cells.price') }}: {{ $w('price_from') }} {{ $c['kg']['lost'] > 0 ? $w('lost', ['kg' => $kg($c['kg']['lost'])]) : '' }}</li>@endif
                    @if ($c['kg']['own'] > 0)<li>{{ $w('own', ['kg' => $kg($c['kg']['own'])]) }}</li>@endif
                    @if (! $c['running'] && $c['size'] === null)<li>{{ $w('no_size') }}</li>@endif
                </ul></section>
        </div>
    </div>

    @if ($extras !== [])
        <section class="card my-4 max-w-3xl text-sm" id="counted"><h2 class="font-semibold">{{ $w('counted.title') }}</h2><p class="help">{{ $w('counted.help') }}</p>
            <form method="POST" action="{{ route('panel.fish_profit.counted', $c['id']) }}">@csrf
                <ul class="mt-1 divide-y divide-gray-100">@foreach ($extras as $line => $e)<li class="py-3">
                    <label class="flex items-start gap-3"><input type="checkbox" name="{{ $line }}" value="1" class="mt-1 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked($e['on']) @disabled(! $mayCount)><span class="grow font-medium">{{ $w('extras.'.$line) }}</span><span class="whitespace-nowrap font-medium">{{ Money::show($e['paisa']) }}</span></label>
                    <p class="pl-8 text-xs text-gray-600">{{ $w('extras_help.'.$line, ['n' => Display::number($e['days'] ?? 0)]) }}</p>
                    @if ($line === 'lease' && $e['empty_days'] > 0)<p class="pl-8 text-xs text-gray-600">{{ $w('lease_empty', ['n' => Display::number($e['empty_days']), 'sum' => Money::show($e['empty_paisa'])]) }}</p>@endif
                    @if ($line === 'linked')<ul class="pl-8 text-xs text-gray-600">@foreach (array_slice($e['lines'], 0, (int) \App\Modules\FishProfit\Support\FishProfitSettings::get('papers_max')) as $l)<li class="flex justify-between gap-3 py-0.5"><span>{{ ProfitPapers::day($l['day']) }} · {{ $l['name'] }}</span><span>{{ Money::show($l['paisa']) }}</span></li>@endforeach</ul>@endif
                </li>@endforeach
                {{-- A line that has no money now keeps the tick it had. --}}</ul>
                @if ($mayCount)@foreach (array_diff(array_keys($c['extras']), array_keys($extras)) as $line)@if ($c['on'][$line])<input type="hidden" name="{{ $line }}" value="1">@endif @endforeach<button type="submit" class="btn-secondary mt-2 print:hidden">{{ $w('counted.save') }}</button>@endif
            </form></section>
    @endif

    @if ($c['kinds'] !== [])<section class="card my-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ $w('kinds.title') }}</h2>
        <table class="mt-1 w-full"><thead><tr class="text-right text-xs text-gray-600"><th class="py-1 text-left font-medium">{{ $w('kinds.name') }}</th>@foreach (['kg', 'share', 'paisa'] as $k)<th class="py-1 pl-3 font-medium">{{ $w('kinds.'.$k) }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-gray-100">@foreach ($c['kinds'] as $k)<tr class="text-right"><td class="py-2 text-left">{{ $k['name'] }}</td><td class="py-2 pl-3">{{ Display::quantity($k['kg']) }}</td><td class="py-2 pl-3">{{ $k['share'] === null ? '' : Display::quantity($k['share']).'%' }}</td><td class="whitespace-nowrap py-2 pl-3">{{ $k['paisa'] > 0 ? Money::show($k['paisa']) : '' }}</td></tr>@endforeach</tbody></table><p class="help">{{ $w('kinds.note') }}</p></section>@endif

    @if ($c['running'] && $c['heads']->alive > 0)
        <section class="card my-4 max-w-3xl text-sm print:hidden" id="if"><h2 class="font-semibold">{{ $w('if.title') }}</h2><p class="help">{{ $w('if.help') }}</p>
            <form method="GET" action="{{ route('panel.fish_profit.show', $c['id']) }}#if" class="mt-2 flex flex-wrap items-end gap-3"><div class="w-40"><x-form.number name="price" :label="$w('if.price')" :value="$price" class="text-lg" /></div><button type="submit" class="btn-secondary">{{ $w('if.button') }}</button></form>
            @if ($if !== null)<p class="mt-3">{{ $w('if.sale', ['kg' => $kg($if['kg']), 'sale' => Money::show($if['sale'])]) }}</p><p class="mt-1 font-semibold">{{ $w($if['left'] >= 0 ? 'if.left' : 'if.short', ['left' => Money::show(abs($if['left']))]) }}</p>@if ($if['even'] !== null)<p class="mt-1 text-gray-600">{{ $w('if.even', ['price' => Money::show($if['even'])]) }}</p>@endif
            @elseif ($asked)<p class="mt-2 text-amber-900">{{ $w($price === null ? 'if.bad' : 'if.no_weight') }}</p>@endif</section>
    @endif
    @allowed('agri.livestock.unit.view')<p class="text-sm print:hidden"><a href="{{ route('panel.fish_cycles.show', $c['id']) }}" class="btn-link !px-0">{{ $w('to_cycle') }}</a></p>@endallowed
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.fish_profit.show', ['cycle' => $c['id'], 'export' => $f])])
</x-layouts.panel>
