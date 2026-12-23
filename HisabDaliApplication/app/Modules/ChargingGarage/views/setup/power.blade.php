{{-- M40.04 The electricity of the garage against the income of charging (/panel/charging/power?month=…). Needs $month, $now (row of the month), $rows (12 months), $meter, $typed, $formats. Added by hand (batch 26). --}}
@php
    use App\Modules\Budgets\Support\Months; use App\Modules\ChargingGarage\Support\Words; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $cash = fn (?int $p) => $p === null ? '—' : ($p < 0 ? '-' : '').Money::show(abs($p)); $unit = fn (?int $m) => $m === null ? '—' : ($m < 0 ? '-' : '').Words::milli(abs($m));
    $lines = [
        ['units', $unit($now['units']), $now['to'] ? ($now['from'] ? __('charging.power.read', ['from' => Display::date(Carbon::parse($now['from'])), 'to' => Display::date(Carbon::parse($now['to']))]) : null) : ($now['units'] !== null ? __('charging.power.from.typed') : __('charging.power.no_units'))],
        ['bill', $cash($now['bill']), $now['bill_from'] ? __('charging.power.from.'.$now['bill_from']) : __('charging.power.no_bill')],
        ['charges', Display::number($now['charges']), $now['unread'] > 0 ? __('charging.power.unread', ['count' => Display::number($now['unread'])]) : null],
        ['sold', $unit($now['sold']), __('charging.power.sold_help')],
        [$now['all_read'] ? 'loss' : 'gap', $unit($now['gap']), __($now['all_read'] ? 'charging.power.loss_help' : 'charging.power.gap_help')],
        ['income', $cash($now['income']), __('charging.power.income_help')],
        ['profit', $cash($now['profit']), __('charging.power.profit_help')],
        ['income_unit', $cash($now['income_unit']), null], ['cost_unit', $cash($now['cost_unit']), null], ['income_charge', $cash($now['income_charge']), null],
    ];
    if ($now['sub'] !== null) { array_splice($lines, 4, 0, [['sub', $unit($now['sub']), __('charging.power.sub_help')]]); }
@endphp
<x-layouts.panel :title="__('charging.nav.power')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('charging.nav.power') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('charging.power.intro') }}</p>
    @include('charging_garage::partials.nav', ['at' => 'power'])
    @include('charging_garage::partials.month', ['go' => fn (string $m) => route('panel.charging.power', ['month' => $m])])
    @if ($meter === null)<p class="card mb-3 border-amber-200 bg-amber-50 text-sm text-amber-900">{{ __('charging.power.no_meter') }} <a href="{{ route('panel.charging.settings') }}" class="underline">{{ __('charging.power.choose_meter') }}</a></p>
    @else<p class="mb-3 text-sm text-gray-600">{{ __('charging.fields.meter_id') }}: @if (Access::allows('core.ledger.meter.view'))<a href="{{ route('panel.meters.show', $meter) }}" class="underline">{{ $meter->name }}</a>@else{{ $meter->name }}@endif · {{ __('charging.power.read_help') }}</p>@endif
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card" aria-label="{{ Months::label($month) }}"><dl class="divide-y divide-gray-100 text-sm">@foreach ($lines as [$key, $value, $help])<div class="flex justify-between gap-3 py-2"><dt class="text-gray-600">{{ __('charging.columns.'.$key) }}@if ($help)<span class="block text-xs text-gray-500">{{ $help }}</span>@endif</dt><dd @class(['shrink-0 text-right font-semibold', 'text-red-700' => $key === 'profit' && $now['profit'] !== null && $now['profit'] < 0])>{{ $value }}</dd></div>@endforeach</dl></section>
        <form method="POST" action="{{ route('panel.charging.power.save') }}" class="card space-y-3 self-start" novalidate aria-labelledby="paper-title">
            @csrf <input type="hidden" name="month" value="{{ $month }}"><h2 id="paper-title" class="font-semibold">{{ __('charging.power.paper', ['month' => Months::label($month)]) }}</h2><p class="help !mt-0">{{ __('charging.power.paper_help') }}</p>
            @error('month')<p class="error" role="alert">{{ $message }}</p>@enderror
            <div class="grid grid-cols-2 gap-3"><x-form.number name="bill" :label="__('charging.fields.bill')" :value="Words::short($typed?->amount_paisa)" /><x-form.number name="bill_units" :label="__('charging.fields.bill_units')" :decimals="3" :value="$typed?->units === null ? null : (float) $typed->units" /></div>
            <button type="submit" class="btn-secondary">{{ __('charging.save') }}</button>
        </form>
    </div>
    <section class="card mt-4 overflow-x-auto p-0 text-sm" aria-label="{{ __('charging.power.year') }}"><table class="w-full"><thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500">@foreach (['month', 'units', 'bill', 'income', 'profit', 'income_unit'] as $c)<th @class(['px-3 py-2 font-medium', 'text-right' => $c !== 'month'])>{{ __('charging.columns.'.$c) }}</th>@endforeach</tr></thead>
        <tbody class="divide-y divide-gray-100">@foreach ($rows as $r)<tr><td class="whitespace-nowrap px-3 py-2"><a href="{{ route('panel.charging.power', ['month' => $r['month']]) }}" class="hover:underline">{{ Months::label($r['month']) }}</a></td><td class="whitespace-nowrap px-3 py-2 text-right">{{ $unit($r['units']) }}</td>@foreach (['bill', 'income', 'profit', 'income_unit'] as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ $cash($r[$c]) }}</td>@endforeach</tr>@endforeach</tbody></table></section>
    @include('charging_garage::partials.formats', ['url' => fn (string $f) => route('panel.charging.power', ['month' => $month, 'export' => $f])])
</x-layouts.panel>
