{{-- M71.02 Some days of the workshop: wood by species, made for the showroom, goods used on orders. Needs $r (MakeFigures::report), $period, $money. Added by hand (batch 42). --}}
@php use App\Modules\FurnitureMakes\Support\MakeFigures; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; $b = CurrentBusiness::get(); $q = fn (int $milli) => Display::quantity(Num::format(abs($milli), 3)); $keep = $period->query(); $mayExport = Access::allows('core.report.report.export'); $orders = Route::has('panel.furniture_orders.show') && Access::allows('commerce.furniture.order.view'); $empty = $r['wood'] === [] && array_sum($r['counts']) === 0; @endphp
<x-layouts.panel :title="__('furniture_makes.report.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('furniture_makes.report.title') }}</h1>
    @include('furniture_goods::partials.nav', ['at' => 'report'])
    @include('bake_goods::partials.period', ['url' => route('panel.furniture_makes.report'), 'keep' => []])
    @if ($empty)<p class="card max-w-xl text-gray-600">{{ __('furniture_makes.report.none') }}</p>@endif

    @if ($r['wood'] !== [])
        <h2 class="mb-2 font-semibold">{{ __('furniture_makes.report.wood') }}</h2>
        <div class="card overflow-x-auto !p-0"><table class="table"><thead><tr><th>{{ __('furniture_makes.columns.species') }}</th>@foreach (['before', ...MakeFigures::MOVES, 'after'] as $c)<th class="text-right">{{ __('furniture_makes.columns.'.$c) }}</th>@endforeach</tr></thead><tbody>
            @foreach ($r['wood'] as $x)<tr><td>{{ $x['species'] === '' ? __('furniture_makes.report.no_species') : $x['species'] }} <span class="block text-gray-600">{{ __('furniture_goods.options.kind.'.$x['kind']) }}</span></td>@foreach (['before', ...MakeFigures::MOVES, 'after'] as $c)<td @class(['text-right', 'font-semibold' => in_array($c, ['before', 'after'], true)])>{{ $x[$c] === 0 ? '' : ($x[$c] < 0 && in_array($c, ['before', 'after'], true) ? '−' : '').$q($x[$c]) }}</td>@endforeach</tr>@endforeach
        </tbody></table></div>
        <p class="help mt-2 max-w-3xl">{{ __('furniture_makes.report.help') }}@if ($r['percent'] !== null) {{ __('furniture_makes.report.percent', ['percent' => Display::quantity($r['percent'])]) }}@endif</p>
        <p class="mb-5 mt-2 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.furniture_makes.print', $keep) }}">{{ __('furniture_makes.paper.print') }}</a>@if ($mayExport)<a class="btn-link !px-0" href="{{ route('panel.furniture_makes.export', $keep) }}">Excel</a>@endif</p>
    @endif

    @foreach (['made', 'goods'] as $part)
        @continue ($r[$part] === [])
        <section class="mb-5 max-w-3xl"><h2 class="mb-2 flex justify-between gap-3 font-semibold"><span>{{ __('furniture_makes.report.'.$part) }}</span>@if ($money)<span>{{ Money::show($part === 'made' ? $r['sums']['show'] : $r['sums']['show'] + $r['sums']['use']) }}</span>@endif</h2>
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($r[$part] as $x)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $x['item']->name }}</span><span class="shrink-0 text-right">@if ($part === 'made')<span class="font-semibold">{{ StockQty::text($x['item'], Num::format($x['qty'], 3), $b) }}</span>@else @if ($x['show'] > 0)<span class="block">{{ __('furniture_makes.columns.show') }}: {{ StockQty::text($x['item'], Num::format($x['show'], 3), $b) }}</span>@endif @if ($x['order'] > 0)<span class="block">{{ __('furniture_makes.columns.order') }}: {{ StockQty::text($x['item'], Num::format($x['order'], 3), $b) }}</span>@endif @endif @if ($money)<span class="block text-gray-600">{{ Money::show($x['paisa']) }}</span>@endif</span></li>@endforeach</ul>
            <p class="mt-2 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.furniture_makes.print', $keep + ['what' => $part]) }}">{{ __('furniture_makes.paper.print') }}</a>@if ($mayExport)<a class="btn-link !px-0" href="{{ route('panel.furniture_makes.export', $keep + ['what' => $part]) }}">Excel</a>@endif</p></section>
    @endforeach

    @if ($r['orders'] !== [])
        <section class="mb-5 max-w-3xl"><h2 class="mb-2 flex justify-between gap-3 font-semibold"><span>{{ __('furniture_makes.report.orders') }}</span>@if ($money)<span>{{ Money::show($r['sums']['use']) }}</span>@endif</h2>
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($r['orders'] as $x)<li class="flex justify-between gap-3 px-4 py-2">@if ($orders)<a class="underline" href="{{ route('panel.furniture_orders.show', $x['operation_id']) }}">{{ Display::digits($x['code']) }}</a>@else<span>{{ Display::digits($x['code']) }}</span>@endif @if ($money)<span>{{ Money::show($x['paisa']) }}</span>@endif</li>@endforeach</ul></section>
    @endif
</x-layouts.panel>
