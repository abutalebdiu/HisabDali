{{-- M40.04 One month by customer. Cards on a phone, a table on a wide screen. Needs $month, $rows, $sums, $unbilled, $formats. Added by hand (batch 26). --}}
@php
    use App\Modules\Budgets\Support\Months; use App\Modules\ChargingGarage\Support\ChargingReport; use App\Modules\ChargingGarage\Support\Words; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $cash = fn (int $p) => $p === 0 ? '' : Money::show($p); $count = fn (int $n) => $n === 0 ? '' : Display::number($n);
    $columns = ['charged', 'parked', 'units', 'nights_paisa', 'month_paisa', 'total', 'paid', 'due'];
    $cell = fn (array $r, string $c) => match ($c) { 'charged', 'parked' => $count($r[$c]), 'units' => $r[$c] === 0 ? '' : Words::milli($r[$c]), default => $cash($r[$c]) };
@endphp
<x-layouts.panel :title="__('charging.nav.month')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('charging.nav.month') }}</h1>
    @include('charging_garage::partials.nav', ['at' => 'month'])
    @include('charging_garage::partials.month', ['go' => fn (string $m) => route('panel.charging.month', ['month' => $m])])
    @if ($unbilled > 0)<a href="{{ route('panel.charging.bills', ['month' => $month]) }}" class="card mb-3 block border-amber-200 bg-amber-50 !py-3 text-sm text-amber-900 hover:underline">{{ trans_choice('charging.unbilled', $unbilled, ['count' => Display::number($unbilled), 'month' => Months::label($month)]) }} →</a>@endif
    <dl class="mb-3 grid grid-cols-3 gap-2 text-sm">@foreach (['total' => '', 'paid' => 'text-emerald-700', 'due' => 'text-amber-800'] as $key => $colour)<div class="card !p-3"><dt class="text-gray-600">{{ __('charging.columns.'.$key) }}</dt><dd class="text-base font-semibold sm:text-xl {{ $colour }}">{{ Money::show($sums[$key]) }}</dd></div>@endforeach</dl>
    @if ($rows === [])<div class="card"><p class="text-sm text-gray-600">{{ __('charging.none') }}</p></div>
    @else
        <ul class="space-y-2 lg:hidden">
            @foreach ($rows as $r)
                <li class="card !p-3 text-sm"><div class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ ChargingReport::customer($r) }}</span>@if ($r['vehicles'] !== '')<span class="block text-xs text-gray-600">{{ $r['vehicles'] }}</span>@endif</span><span class="shrink-0 font-semibold">{{ $cash($r['total']) }}</span></div>
                    <p class="mt-1 text-xs text-gray-600">{{ implode(' · ', array_filter([$r['charged'] > 0 ? trans_choice('charging.charges', $r['charged'], ['count' => Display::number($r['charged'])]) : null, $r['parked'] > 0 ? trans_choice('charging.parked_nights', $r['parked'], ['count' => Display::number($r['parked'])]) : null, $r['units'] > 0 ? Words::milli($r['units']) : null, $r['due'] > 0 ? __('charging.columns.due').' '.Money::show($r['due']) : null])) }}</p></li>
            @endforeach
        </ul>
        <div class="card hidden overflow-x-auto p-0 text-sm lg:block"><table class="w-full">
            <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500"><th class="px-3 py-2 font-medium">{{ __('charging.columns.customer') }}</th>@foreach ($columns as $c)<th class="px-3 py-2 text-right font-medium">{{ __('charging.columns.'.$c) }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-gray-100">@foreach ($rows as $r)<tr><td class="px-3 py-2"><span class="font-medium">{{ ChargingReport::customer($r) }}</span>@if ($r['vehicles'] !== '')<span class="block text-xs text-gray-600">{{ $r['vehicles'] }}</span>@endif</td>@foreach ($columns as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ $cell($r, $c) }}</td>@endforeach</tr>@endforeach</tbody>
            <tfoot><tr class="border-t border-gray-300 font-semibold"><td class="px-3 py-2">{{ __('charging.columns.all') }}</td>@foreach ($columns as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ $cell($sums, $c) }}</td>@endforeach</tr></tfoot>
        </table></div>
        <p class="mt-2 text-xs text-gray-500">{{ __('charging.month_help') }}</p>
        @include('charging_garage::partials.formats', ['url' => fn (string $f) => route('panel.charging.month', ['month' => $month, 'export' => $f])])
    @endif
</x-layouts.panel>
