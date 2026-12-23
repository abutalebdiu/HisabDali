{{-- M40.02 Fuel by pump, and what is owed to each. Needs $period, $rows, $formats. Added by hand (batch 25). --}}
@php use App\Modules\FuelLogs\Support\FuelSheets; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; @endphp
<x-layouts.panel :title="__('fuel_logs.nav.pumps')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('fuel_logs.nav.pumps') }}</h1>
    @include('fuel_logs::partials.nav', ['at' => 'pumps'])
    @include('fuel_logs::partials.period', ['action' => route('panel.fuel_logs.pumps')])
    @if ($rows === [])<div class="card"><p class="text-sm text-gray-600">{{ __('fuel_logs.none') }}</p></div>
    @else
        <ul class="card divide-y divide-gray-100 !py-1 text-sm">
            @foreach ($rows as $r)
                <li class="flex items-start justify-between gap-3 py-2.5"><span class="min-w-0">@if ($r['key'] !== null)<a href="{{ route('panel.fuel_logs.index', ['pump' => $r['key']] + $period->query()) }}" class="block font-medium hover:underline">{{ $r['name'] }}</a>@else<span class="block font-medium">{{ __('fuel_logs.no_pump') }}</span>@endif<span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([FuelSheets::quantities($r['qty']), $r['credit'] > 0 ? __('fuel_logs.credit_of', ['amount' => Money::show($r['credit'])]) : null])) }}</span>
                    @if (($r['owed'] ?? 0) !== 0)<span @class(['block text-xs font-medium', 'text-amber-800' => $r['owed'] > 0])>{{ __($r['owed'] > 0 ? 'fuel_logs.owed' : 'fuel_logs.ahead', ['amount' => Money::show($r['owed'])]) }}@if ($r['owed'] > 0 && Access::allows('core.purchase.supplier_payment.create')) · <a href="{{ route('panel.supplier_payments.create', ['party' => $r['party']->getKey()]) }}" class="underline">{{ __('fuel_logs.pay') }}</a>@endif</span>@endif</span>
                    <span class="shrink-0 font-semibold">{{ Money::show($r['paisa']) }}</span></li>
            @endforeach
        </ul>
        <p class="mt-2 text-xs text-gray-500">{{ __('fuel_logs.pumps_help') }}</p>
        @include('fuel_logs::partials.formats', ['url' => fn (string $f) => route('panel.fuel_logs.pumps', ['export' => $f] + $period->query())])
    @endif
</x-layouts.panel>
