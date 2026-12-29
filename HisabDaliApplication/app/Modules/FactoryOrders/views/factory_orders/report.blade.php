{{-- M70.02 Production of some days by product, and the materials used. Needs $r (FactoryFigures::report), $period, $money, $sees. Added by hand (batch 41). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\Access; use App\Support\Display; $b = \App\Support\Access\CurrentBusiness::get(); $q = fn (int $milli) => Display::quantity(Num::format($milli, 3)); $keep = $period->query(); $mayExport = Access::allows('core.report.report.export'); @endphp
<x-layouts.panel :title="__('factory_orders.report.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('factory_orders.report.title') }}</h1>
    @include('factory_goods::partials.nav', ['at' => 'report'])
    @include('bake_goods::partials.period', ['url' => route('panel.factory_orders.report'), 'keep' => []])
    @if ($r['products'] === [])<p class="card max-w-xl text-gray-600">{{ __('factory_orders.report.none') }}</p>
    @else
        <div class="card overflow-x-auto !p-0"><table class="table"><thead><tr><th>{{ __('factory_orders.columns.name') }}</th>@foreach (['planned', 'good', 'spoilt', 'pct', ...($money ? ['worth', 'waste'] : [])] as $c)<th class="text-right">{{ __('factory_orders.columns.'.$c) }}</th>@endforeach</tr></thead><tbody>
            @foreach ($r['products'] as $x)<tr><td>{{ $x['item']->name }} <span class="text-gray-600">({{ $x['item']->unitSymbol() }})</span></td><td class="text-right">{{ $x['planned'] > 0 ? $q($x['planned']) : '' }}</td><td class="text-right font-semibold">{{ $q($x['good']) }}</td><td class="text-right">{{ $x['spoilt'] > 0 ? $q($x['spoilt']) : '' }}</td><td class="text-right">{{ $x['pct'] ? Display::quantity($x['pct']).'%' : '' }}</td>@if ($money)<td class="text-right">{{ Money::show($x['made']) }}</td><td class="text-right">{{ $x['waste'] > 0 ? Money::show($x['waste']) : '' }}</td>@endif</tr>@endforeach
            @if ($money)<tr class="font-semibold"><td colspan="5">{{ __('factory_orders.all') }}</td><td class="text-right">{{ Money::show($r['made']) }}</td><td class="text-right">{{ $r['waste'] > 0 ? Money::show($r['waste']) : '' }}</td></tr>@endif
        </tbody></table></div>
        <p class="help mt-3 max-w-3xl">{{ __('factory_orders.report.help') }} @if ($money){{ __('factory_orders.wages_next') }}@endif</p>
        <p class="mt-3 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.factory_orders.print', $keep) }}">{{ __('factory_orders.paper.print') }}</a>@if ($mayExport)<a class="btn-link !px-0" href="{{ route('panel.factory_orders.export', $keep) }}">Excel</a>@endif</p>

        @if ($sees && $r['materials'] !== [])
            <section class="card mt-5 max-w-3xl !p-0"><h2 class="flex justify-between gap-3 px-4 pt-3 font-semibold"><span>{{ __('factory_orders.report.materials') }}</span>@if ($money)<span>{{ Money::show($r['in']) }}</span>@endif</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($r['materials'] as $m)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $m['item']->name }}</span><span class="shrink-0 text-right"><span class="font-semibold">{{ StockQty::text($m['item'], Num::format($m['used'], 3), $b) }}</span>@if ($money)<span class="block text-gray-600">{{ Money::show($m['paisa']) }}</span>@endif</span></li>@endforeach</ul></section>
            @if ($r['leftovers'] !== [])<section class="card mt-3 max-w-3xl !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('factory_orders.report.leftovers') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($r['leftovers'] as $m)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $m['item']->name }}</span><span class="shrink-0 text-right"><span class="font-semibold">{{ StockQty::text($m['item'], Num::format($m['qty'], 3), $b) }}</span>@if ($money)<span class="block text-gray-600">{{ Money::show($m['paisa']) }}</span>@endif</span></li>@endforeach</ul></section>@endif
            <p class="mt-3 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.factory_orders.print', $keep + ['what' => 'materials']) }}">{{ __('factory_orders.paper.print') }}</a>@if ($mayExport)<a class="btn-link !px-0" href="{{ route('panel.factory_orders.export', $keep + ['what' => 'materials']) }}">Excel</a>@endif</p>
        @endif
    @endif
</x-layouts.panel>
