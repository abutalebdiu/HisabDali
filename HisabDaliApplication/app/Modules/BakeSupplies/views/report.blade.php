{{-- M67.04 Given and come back of some days by outlet or good. Needs $period, $by, $rows, $formats. Written by hand (batch 40). --}}
@php use App\Modules\BakeSupplies\Support\SupplyReport; use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []); $good = $by === 'good'; @endphp
<x-layouts.panel :title="__('bake_supplies.report')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('bake_supplies.report') }}</h1>
    @include('bake_supplies::partials.nav', ['at' => 'report'])
    @include('site_credits::partials.period', ['to' => 'panel.bake_supplies.report', 'keep' => ['by' => $by]])
    <div class="mb-3 flex flex-wrap gap-2 text-sm print:hidden">@foreach (['outlet', 'good'] as $k)<a href="{{ route('panel.bake_supplies.report', $days + ['by' => $k]) }}" @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $by, 'border-gray-200 bg-white text-gray-600' => $k !== $by])>{{ __('bake_supplies.columns.'.$k) }}</a>@endforeach</div>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.bake_supplies.report', $days + ['by' => $by, 'export' => $f])])
    @if ($rows === [])<p class="card text-gray-600">{{ __('bake_supplies.report_none') }}</p>@else
        <div class="card overflow-x-auto p-0"><table class="table"><thead><tr><th>{{ __('bake_supplies.columns.'.$by) }}</th>@foreach ($good ? ['given', 'back', 'waste', 'share', 'net'] : ['given_sum', 'back_sum', 'share', 'net'] as $k)<th class="text-right">{{ __('bake_supplies.columns.'.$k) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($rows as $r)<tr><td>{{ $r['name'] }}</td>@foreach ($good ? ['given', 'back', 'waste'] : ['given_sum', 'back_sum'] as $k)<td class="text-right">{{ $good ? Fmt::qty($r[$k], $r['unit']) : Money::show($r[$k]) }}</td>@endforeach<td class="text-right">{{ SupplyReport::share($r['share']) }}</td><td class="text-right">{{ Money::show($r['net']) }}</td></tr>@endforeach</tbody>
            <tfoot><tr class="font-semibold"><td colspan="{{ $good ? 5 : 4 }}">{{ __('bake_supplies.total') }}</td><td class="text-right">{{ Money::show(array_sum(array_column($rows, 'net'))) }}</td></tr></tfoot></table></div>
        <p class="mt-2 text-xs text-gray-600">{{ __('bake_supplies.report_help') }}</p>
    @endif
</x-layouts.panel>
