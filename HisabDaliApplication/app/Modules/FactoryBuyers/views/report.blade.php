{{-- M70.05 Orders of buyers of some days by buyer, product or month. Needs $period, $by, $sum, $formats. Written by hand (batch 42). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\FactoryBuyers\Support\BuyerBook; use App\Modules\FactoryBuyers\Support\BuyerReport; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []); $money = ['total', 'billed', 'back', 'paid', 'due', 'over'];
@endphp
<x-layouts.panel :title="__('factory_buyers.report')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('factory_buyers.report') }}</h1>
    @include('factory_buyers::partials.nav', ['at' => 'report'])
    @include('site_credits::partials.period', ['to' => 'panel.factory_buyers.report', 'keep' => ['by' => $by]])
    <div class="mb-3 flex flex-wrap gap-2 text-sm print:hidden">@foreach (BuyerBook::BY as $k)<a href="{{ route('panel.factory_buyers.report', $days + ['by' => $k]) }}" @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $by, 'border-gray-200 bg-white text-gray-600' => $k !== $by])>{{ __('factory_buyers.columns.'.$k) }}</a>@endforeach</div>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.factory_buyers.report', $days + ['by' => $by, 'export' => $f])])
    @if ($sum['rows'] === [])<p class="card max-w-2xl text-gray-600">{{ __('factory_buyers.report_none') }}</p>
    @elseif ($by === 'product')
        <div class="card overflow-x-auto p-0"><table class="table"><thead><tr><th>{{ __('factory_buyers.columns.good') }}</th>@foreach (['ordered', 'given', 'left', 'billed'] as $k)<th class="text-right">{{ __('factory_buyers.columns.'.$k) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($sum['rows'] as $r)<tr><td>{{ $r['name'] }}</td>@foreach (['ordered', 'given', 'left'] as $k)<td class="text-right">{{ Fmt::qty($r[$k], $r['unit']) }}</td>@endforeach<td class="text-right">{{ Money::show($r['billed']) }}</td></tr>@endforeach</tbody>
            <tfoot><tr class="font-semibold"><td colspan="4">{{ __('factory_buyers.total') }}</td><td class="text-right">{{ Money::show($sum['sum']['billed']) }}</td></tr></tfoot></table></div>
        <p class="help max-w-3xl">{{ __('factory_buyers.report_help') }} {{ __('factory_buyers.report_product') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table"><thead><tr><th>{{ __('factory_buyers.columns.'.$by) }}</th>@foreach (['orders', ...$money] as $k)<th class="text-right">{{ __('factory_buyers.columns.'.$k) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($sum['rows'] as $r)<tr><td>{{ BuyerReport::name($by, $r['name']) }}</td><td class="text-right">{{ Display::number($r['orders']) }}</td>@foreach ($money as $k)<td class="text-right">{{ Money::show($r[$k]) }}</td>@endforeach</tr>@endforeach</tbody>
            <tfoot><tr class="font-semibold"><td>{{ __('factory_buyers.total') }}</td><td class="text-right">{{ Display::number($sum['sum']['orders']) }}</td>@foreach ($money as $k)<td class="text-right">{{ Money::show($sum['sum'][$k]) }}</td>@endforeach</tr></tfoot></table></div>
        <p class="help max-w-3xl">{{ __('factory_buyers.report_help') }}</p>
    @endif
</x-layouts.panel>
