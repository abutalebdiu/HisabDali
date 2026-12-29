{{-- M70.04 One product: one piece beside its selling price, and each order with its own cost. Needs $item, $p (ProductCosts::product), $period, $share. Written by hand (batch 42). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\FactoryCosts\Support\ProductCosts; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $unit = $item->unitSymbol(); $row = $p['row']; $code = fn (array $o) => Display::digits((string) $o['order']->operation->code);
@endphp
<x-layouts.panel :title="$item->name">
    <a href="{{ route('panel.factory_costs.index') }}" class="btn-link !px-0">← {{ __('factory_costs.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $item->name }}</h1>
    @include('factory_costs::partials.period', ['url' => route('panel.factory_costs.show', $item->id)])
    @if ($row === null)<p class="card max-w-3xl text-gray-600">{{ __('factory_costs.show.none') }}</p>@else
        <dl class="mb-3 grid max-w-3xl grid-cols-2 gap-2 sm:grid-cols-4">
            <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('factory_costs.one', ['unit' => $unit]) }}</dt><dd class="text-lg font-semibold">{{ $row['one'] === null ? '—' : Money::show($row['one']) }}</dd></div>
            <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('factory_costs.show.sell') }}</dt><dd class="text-lg font-semibold">{{ $p['sell'] === null ? '—' : Money::show($p['sell']) }}</dd>@if ($p['sell'] === null)<dd class="text-xs text-gray-600">{{ __('factory_costs.show.no_sell') }}</dd>@endif</div>
            @if ($p['left'] !== null)<div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('factory_costs.show.'.($p['left'] < 0 ? 'less' : 'left'), ['unit' => $unit]) }}</dt><dd @class(['text-lg font-semibold', 'text-red-700' => $p['left'] < 0])>{{ Money::show(abs($p['left'])) }}</dd></div>@endif
            @if ($p['store'] !== null)<div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('factory_costs.show.store', ['unit' => $unit]) }}</dt><dd class="text-lg font-semibold">{{ Money::show($p['store']) }}</dd></div>@endif
        </dl>
        @if ($row['one'] === null)<p class="mb-3 max-w-3xl text-sm text-amber-800">{{ __('factory_costs.no_good') }}</p>@endif
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('factory_costs.made', ['qty' => Fmt::qty($row['good'], $unit)]) }}</h2>@include('factory_costs::partials.parts', ['c' => $row])
            @if ($p['without']['wages'] + $p['without']['open'] !== 0)<p class="mt-1 text-sm text-gray-600">{{ __('factory_costs.show.without') }}: {{ Money::signed($p['without']['wages'] + $p['without']['open']) }}</p>@endif</section>
        @if ($p['dearest'] !== null)<dl class="mb-4 grid max-w-3xl grid-cols-1 gap-2 text-sm sm:grid-cols-2">@foreach (['dearest', 'cheapest'] as $k)<div class="card !p-3"><dt class="text-gray-600">{{ __('factory_costs.show.'.$k) }}</dt><dd><a class="font-medium underline" href="{{ route('panel.factory_costs.order', $p[$k]['order']->id) }}">{{ $code($p[$k]) }}</a>: <strong>{{ Money::show($p[$k]['one']) }}</strong></dd></div>@endforeach</dl>@endif
        @if ($p['orders'] !== [])
            <h2 class="mb-2 font-semibold">{{ __('factory_costs.show.orders') }}</h2>
            <ul class="card max-w-3xl divide-y divide-gray-100 !py-1 text-sm">@foreach ($p['orders'] as $o)<li class="py-3"><div class="flex items-start justify-between gap-3"><span class="min-w-0"><a class="font-medium underline" href="{{ route('panel.factory_costs.order', $o['order']->id) }}">{{ $code($o) }}</a> <span class="text-gray-600">{{ Display::date($o['order']->start_on) }}</span><span class="block text-gray-600">{{ __('factory_costs.made', ['qty' => Fmt::qty($o['good'], $unit)]) }} · {{ Money::signed($o['total']) }}</span></span>
                <span class="shrink-0 text-right"><span class="block text-xs text-gray-600">{{ __('factory_costs.one', ['unit' => $unit]) }}</span><strong class="text-base">{{ $o['one'] === null ? '—' : Money::show($o['one']) }}</strong></span></div>
                @if (count($o['list']) > 0)<details class="mt-1"><summary class="cursor-pointer text-emerald-700">{{ __('factory_costs.show.runs') }}</summary><ul class="mt-1 space-y-1">@foreach ($o['list'] as $x)<li class="flex justify-between gap-3"><span>{{ Display::date($x['day']) }}: {{ Fmt::qty($x['good'], $unit) }}</span><span class="text-gray-600">{{ $x['one'] === null ? '' : __('factory_costs.show.run_one', ['unit' => $unit, 'sum' => Money::show($x['one'])]) }}</span></li>@endforeach</ul></details>@endif</li>@endforeach</ul>
            @if ($share !== ProductCosts::NONE)<p class="help max-w-3xl">{{ __('factory_costs.show.shared') }}</p>@endif
        @endif
        <p class="mt-3 max-w-3xl text-sm text-gray-600">{{ __('factory_costs.twice') }}</p>
    @endif
</x-layouts.panel>
