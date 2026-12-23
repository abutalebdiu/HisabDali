{{-- M40.02 All vehicles in one month. Cards on a phone, a table on a wide screen. Needs $month, $rows, $sums, $formats. Added by hand (batch 25). --}}
@php
    use App\Modules\FuelLogs\Support\FuelReport; use App\Modules\FuelLogs\Support\FuelSheets; use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display;
    $open = fn ($v) => route('panel.fuel_logs.vehicle', $v); $cash = fn (int $p) => $p === 0 ? '' : Money::show($p);
@endphp
<x-layouts.panel :title="__('fuel_logs.nav.month')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('fuel_logs.nav.month') }}</h1>
    @include('fuel_logs::partials.nav', ['at' => 'month'])
    @include('vehicle_costs::partials.month', ['go' => fn (string $m) => route('panel.fuel_logs.month', ['month' => $m])])
    @include('fuel_logs::partials.sums')
    @if ($rows === [])<div class="card"><p class="text-sm text-gray-600">{{ __('fuel_logs.none') }}</p></div>
    @else
        <ul class="space-y-2 lg:hidden">
            @foreach ($rows as $r)
                <li class="card !p-3 text-sm"><a href="{{ $open($r['vehicle']) }}" class="flex items-start justify-between gap-3"><span class="min-w-0 font-medium hover:underline">{{ Vehicles::label($r['vehicle']) }}</span><span class="shrink-0 font-semibold">{{ Money::show($r['sums']['paisa']) }}</span></a>
                    <p class="mt-1 text-xs text-gray-600">{{ implode(' · ', array_filter([FuelSheets::quantities($r['sums']['qty']), FuelReport::pers($r['per']), $r['per_km'] ? __('fuel_logs.per_km', ['amount' => Money::show($r['per_km']['per_km'])]) : null])) }}</p>
                    @if ($r['sums']['open'] > 0)<p class="mt-1 text-xs text-amber-800">{{ __('fuel_logs.columns.open') }} {{ Money::show($r['sums']['open']) }}</p>@endif
                    @if ($r['watch'] > 0)<p class="mt-1 text-xs text-amber-800">{{ __('fuel_logs.compare') }} ({{ Display::number($r['watch']) }})</p>@endif</li>
            @endforeach
        </ul>
        <div class="card hidden overflow-x-auto p-0 text-sm lg:block"><table class="w-full">
            <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500">@foreach (['vehicle', 'qty', 'sum', 'booked', 'driver_paid', 'open', 'per', 'per_km'] as $c)<th @class(['px-3 py-2 font-medium', 'text-right' => $c !== 'vehicle'])>{{ __('fuel_logs.columns.'.$c) }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-gray-100">@foreach ($rows as $r)<tr><td class="px-3 py-2"><a href="{{ $open($r['vehicle']) }}" class="font-medium hover:underline">{{ Vehicles::label($r['vehicle']) }}</a>@if ($r['watch'] > 0)<span class="block text-xs text-amber-800">{{ __('fuel_logs.compare') }} ({{ Display::number($r['watch']) }})</span>@endif</td>
                @foreach ([FuelSheets::quantities($r['sums']['qty']), Money::show($r['sums']['paisa']), $cash($r['sums']['booked']), $cash($r['sums']['driver']), $cash($r['sums']['open']), FuelReport::pers($r['per']), $r['per_km'] ? Money::show($r['per_km']['per_km']) : ''] as $cell)<td class="whitespace-nowrap px-3 py-2 text-right">{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
        </table></div>
        <p class="mt-2 text-xs text-gray-500">{{ __('fuel_logs.month_help') }}</p>
        @include('fuel_logs::partials.formats', ['url' => fn (string $f) => route('panel.fuel_logs.month', ['month' => $month, 'export' => $f])])
    @endif
</x-layouts.panel>
