{{-- M57.05 Cost and profit of one flock. Needs $flock, $name, $r (FlockResult::of), $cells (FlockWords::cells), $missing, $price, $weight, $if, $formats, $mayCost, $maySell. Added by hand (batch 35). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PoultryProfit\Support\FlockWords; use App\Support\Display; use Carbon\CarbonImmutable;
    $left = $r['profit']; $word = $left >= 0 ? 'kept' : ($r['running'] ? 'spent' : 'short');
@endphp
<x-layouts.panel :title="__('poultry_profit.title').': '.$name">
    <a href="{{ route('panel.poultry_profit.index') }}" class="btn-link !px-0">← {{ __('poultry_profit.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $name }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $cells['use'] }} · {{ Display::date(CarbonImmutable::parse($r['from'])) }} · {{ $cells['days'] }}</p>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    <dl class="mb-2 grid max-w-3xl grid-cols-2 gap-2 text-sm sm:grid-cols-3">
        @foreach (['cost' => $r['money']['cost'], 'income' => $r['money']['income']] as $k => $paisa)<div class="card !p-3"><dt class="text-gray-600">{{ __('poultry_profit.cells.'.$k) }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::signed($paisa) }}</dd></div>@endforeach
        <div class="card !p-3"><dt class="text-gray-600">{{ __('poultry_profit.'.$word) }}</dt><dd @class(['text-base font-semibold sm:text-xl', 'text-red-700' => $left < 0 && ! $r['running'], 'text-emerald-700' => $left >= 0])>{{ Money::show(abs($left)) }}</dd></div>
    </dl>
    @if ($r['running'])<p class="mb-3 max-w-3xl text-sm text-amber-900">{{ __('poultry_profit.running_note') }}</p>@endif
    <div class="mb-4 flex flex-wrap gap-2 print:hidden">
        @if ($r['running'] && $maySell)<a href="{{ route('panel.poultry_sales.create', ['what' => 'birds', 'of' => $flock->id]) }}" class="btn-primary">{{ __('poultry_profit.sell') }}</a>@endif
        @if ($r['running'] && $mayCost)<a href="{{ route('panel.expenses.create', ['operation' => $flock->operation_id]) }}" class="btn-secondary">{{ __('poultry_profit.add_cost') }}</a>@endif
        @if (Route::has('panel.poultry_flocks.show'))@allowed('agri.livestock.unit.view')<a href="{{ route('panel.poultry_flocks.show', $flock) }}" class="btn-secondary">{{ __('poultry_profit.to_flock') }}</a>@endallowed @endif
    </div>

    <div class="grid max-w-3xl gap-4 md:grid-cols-2">
        @foreach (FlockWords::GROUPS as $group => $keys)
            @php $there = array_filter(array_intersect_key($cells, array_flip($keys)), fn ($c) => $c !== null); $there = array_replace(array_intersect_key(array_flip($keys), $there), $there); unset($there['use'], $there['days']); @endphp
            @if ($there !== [])
                <section class="card text-sm" aria-label="{{ __('poultry_profit.groups.'.$group) }}"><h2 class="font-semibold">{{ __('poultry_profit.groups.'.$group) }}</h2>
                    <dl class="mt-1 divide-y divide-gray-100">@foreach ($there as $c => $said)<div @class(['flex justify-between gap-3 py-2', 'font-semibold' => in_array($c, FlockWords::BOLD, true)])><dt>{{ __('poultry_profit.cells.'.$c) }}</dt><dd class="text-right">{{ $said }}</dd></div>
                        @if ($c === 'other')@foreach ($r['others'] as $o)<div class="flex justify-between gap-3 py-1 pl-4 text-xs text-gray-600"><dt>{{ $o['name'] }}</dt><dd>{{ Money::signed($o['paisa']) }}</dd></div>@endforeach @endif @endforeach</dl></section>
            @endif
        @endforeach
    </div>

    @if ($r['running'] && $r['now']['alive'] > 0)<div class="mt-4">@include('poultry_profit::partials.if_sold')</div>@endif

    @if ($missing !== [])<section class="card my-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ __('poultry_profit.missing') }}</h2><ul class="mt-1 list-disc space-y-1 pl-5 text-gray-700">@foreach ($missing as $m)<li>{{ $m }}</li>@endforeach</ul></section>@endif
    @if ($r['facts'] !== [] || $r['live']['paisa'] !== null)
        <details class="card my-4 max-w-3xl text-sm"><summary class="cursor-pointer font-semibold">{{ __('poultry_profit.made_from') }}</summary>
            <ul class="mt-2 space-y-2">@foreach ($r['facts'] as $fact)<li><strong>{{ __('livestock_books.facts.'.$fact['key']) }}: {{ $fact['value'] }}</strong>@foreach ($fact['from'] as $said)<span class="block text-gray-600">{{ $said }}</span>@endforeach</li>@endforeach
                @if ($r['live']['paisa'] !== null)<li class="text-gray-600">{{ __('poultry_profit.live_from', ['cost' => Money::show($r['money']['cost']), 'kg' => Display::quantity(round($r['live']['kg'], 2))]) }} {{ $r['live']['said'] ?? '' }}</li>@endif</ul></details>
    @endif
    <p class="text-sm"><a href="{{ route('panel.livestock_books.one', 'b-'.$flock->id) }}" class="btn-link !px-0">{{ __('poultry_profit.lines') }}</a></p>
    <p class="text-xs text-gray-500">{{ __('poultry_profit.income_note') }}</p>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.poultry_profit.show', ['batch' => $flock->id, 'export' => $f])])
</x-layouts.panel>
