{{-- M67.03 Orders for events of some days by month or occasion. Needs $period, $by, $sum, $formats. Written by hand (batch 40). --}}
@php use App\Modules\BakeOrders\Support\OrderReport; use App\Modules\Ledger\Support\Money; use App\Support\Display; $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []); @endphp
<x-layouts.panel :title="__('bake_orders.report')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('bake_orders.report') }}</h1>
    @include('bake_orders::partials.nav', ['at' => 'report'])
    @include('site_credits::partials.period', ['to' => 'panel.bake_orders.report', 'keep' => ['by' => $by]])
    <div class="mb-3 flex flex-wrap gap-2 text-sm print:hidden">@foreach (['month', 'occasion'] as $k)<a href="{{ route('panel.bake_orders.report', $days + ['by' => $k]) }}" @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $by, 'border-gray-200 bg-white text-gray-600' => $k !== $by])>{{ __('bake_orders.columns.'.$k) }}</a>@endforeach</div>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.bake_orders.report', $days + ['by' => $by, 'export' => $f])])
    @if ($sum['rows'] === [])<p class="card text-gray-600">{{ __('bake_orders.report_none') }}</p>@else
        <div class="card overflow-x-auto p-0"><table class="table"><thead><tr><th>{{ __('bake_orders.columns.'.$by) }}</th>@foreach (['orders', 'total', 'paid', 'due'] as $k)<th class="text-right">{{ __('bake_orders.columns.'.$k) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($sum['rows'] as $r)<tr><td>{{ OrderReport::name($by, $r['name']) }}</td><td class="text-right">{{ Display::number($r['orders']) }}</td>@foreach (['total', 'paid', 'due'] as $k)<td class="text-right">{{ Money::show($r[$k]) }}</td>@endforeach</tr>@endforeach</tbody>
            <tfoot><tr class="font-semibold"><td>{{ __('bake_orders.total') }}</td><td class="text-right">{{ Display::number($sum['orders']) }}</td>@foreach (['total', 'paid', 'due'] as $k)<td class="text-right">{{ Money::show($sum[$k]) }}</td>@endforeach</tr></tfoot></table></div>
        <p class="mt-2 text-xs text-gray-600">{{ __('bake_orders.report_help') }}</p>
    @endif
</x-layouts.panel>
