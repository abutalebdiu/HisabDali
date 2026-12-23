{{--
    M37.05 Every vehicle with its cost, income and what is left in a month
    (/panel/vehicle_costs?month=2026-12). Cards on a phone, a table on a wide
    screen. Needs $month, $rows, $sums, $sees (income), $repeats, $loose,
    $formats. Added by hand (batch 24).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\VehicleCosts\Support\VehicleCostSettings; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Access\Access;
    $costs = VehicleCostSettings::costKinds($sums);
    $here = fn (array $q = []) => route('panel.vehicle_costs.index', $q + ['month' => $month]);
    $open = fn ($vehicle) => route('panel.vehicle_costs.vehicle', ['vehicle' => $vehicle, 'month' => $month]);
@endphp
<x-layouts.panel :title="__('vehicle_costs.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('vehicle_costs.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('vehicle_costs.intro') }}</p></div>
        @if ($rows !== [])
            <div class="flex flex-wrap gap-2">
                @allowed('transport.vehicle.cost.manage')<a href="{{ route('panel.vehicle_costs.jobs.create') }}" class="btn-primary">+ {{ __('vehicle_costs.new') }}</a>@endallowed
                @allowed('core.ledger.expense.create')<a href="{{ route('panel.expenses.create') }}" class="btn-secondary">{{ __('vehicle_costs.other_cost') }}</a>@endallowed
            </div>
        @endif
    </div>
    @include('vehicle_costs::partials.nav', ['at' => 'costs'])
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif

    @if ($rows === [])
        <div class="card"><p class="text-gray-600">{{ __('vehicle_costs.no_vehicles') }}</p>@allowed('transport.vehicle.vehicle.manage')<a href="{{ route('panel.vehicles.create') }}" class="btn-primary mt-3">{{ __('vehicle_costs.add_vehicle') }}</a>@endallowed</div>
    @else
        @include('vehicle_costs::partials.month', ['go' => fn (string $m) => route('panel.vehicle_costs.index', ['month' => $m])])
        <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
            <div class="card !p-3"><dt class="text-gray-600">{{ __('vehicle_costs.columns.cost') }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::signed($sums['cost']) }}</dd></div>
            @if ($sees)
                <div class="card !p-3"><dt class="text-gray-600">{{ __('vehicle_costs.columns.income') }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::signed($sums['income']) }}</dd></div>
                <div class="card !p-3"><dt class="text-gray-600">{{ __($sums['left'] < 0 ? 'vehicle_costs.short_by' : 'vehicle_costs.columns.left') }}</dt><dd @class(['text-base font-semibold sm:text-xl', 'text-red-700' => $sums['left'] < 0, 'text-emerald-700' => $sums['left'] >= 0])>{{ Money::show($sums['left']) }}</dd></div>
            @endif
        </dl>

        <ul class="space-y-2 lg:hidden">
            @foreach ($rows as $r)
                @php $left = $r['money']['income'] - $r['money']['cost']; $shown = array_filter(array_intersect_key($r['kinds'], array_flip($costs))); @endphp
                <li class="card !p-3 text-sm">
                    <a href="{{ $open($r['vehicle']) }}" class="flex items-start justify-between gap-3"><span class="min-w-0 font-medium hover:underline">{{ Vehicles::label($r['vehicle']) }}</span><span class="shrink-0 text-right"><span class="block text-xs text-gray-500">{{ __('vehicle_costs.columns.cost') }}</span><span class="font-semibold">{{ Money::signed($r['money']['cost']) }}</span></span></a>
                    @if ($shown !== [])<p class="mt-1 text-xs text-gray-600">@foreach ($shown as $kind => $paisa){{ __('vehicle_costs.kinds.'.$kind) }} {{ Money::signed($paisa) }}@if (! $loop->last) · @endif @endforeach</p>@elseif ($r['money']['income'] === 0)<p class="mt-1 text-xs text-gray-500">{{ __('vehicle_costs.no_money') }}</p>@endif
                    @if ($sees && $r['money']['income'] !== 0)<p class="mt-1 text-xs">{{ __('vehicle_costs.columns.income') }} {{ Money::signed($r['money']['income']) }} · <span @class(['font-medium', 'text-red-700' => $left < 0, 'text-emerald-700' => $left >= 0])>{{ __($left < 0 ? 'vehicle_costs.short_by' : 'vehicle_costs.columns.left') }} {{ Money::show($left) }}</span></p>@endif
                    @include('vehicle_costs::partials.repeats', ['repeats' => array_slice($repeats[(string) $r['vehicle']->getKey()] ?? [], 0, 2)])
                </li>
            @endforeach
        </ul>

        <div class="card hidden overflow-x-auto p-0 text-sm lg:block">
            <table class="w-full">
                <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500"><th class="px-3 py-2 font-medium">{{ __('vehicle_costs.columns.vehicle') }}</th>@foreach ([...$costs, 'cost', ...($sees ? ['income', 'left'] : [])] as $c)<th class="px-3 py-2 text-right font-medium">{{ __('vehicle_costs.columns.'.$c) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($rows as $r)
                        @php $left = $r['money']['income'] - $r['money']['cost']; @endphp
                        <tr>
                            <td class="px-3 py-2"><a href="{{ $open($r['vehicle']) }}" class="font-medium hover:underline">{{ Vehicles::label($r['vehicle']) }}</a>@include('vehicle_costs::partials.repeats', ['repeats' => array_slice($repeats[(string) $r['vehicle']->getKey()] ?? [], 0, 2)])</td>
                            @foreach ($costs as $kind)<td class="whitespace-nowrap px-3 py-2 text-right">{{ ($r['kinds'][$kind] ?? 0) === 0 ? '' : Money::signed($r['kinds'][$kind]) }}</td>@endforeach
                            <td class="whitespace-nowrap px-3 py-2 text-right font-semibold">{{ Money::signed($r['money']['cost']) }}</td>
                            @if ($sees)<td class="whitespace-nowrap px-3 py-2 text-right">{{ Money::signed($r['money']['income']) }}</td><td @class(['whitespace-nowrap px-3 py-2 text-right font-semibold', 'text-red-700' => $left < 0])>{{ Money::signed($left) }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
                @if (count($rows) > 1)
                    <tfoot><tr class="border-t border-gray-200 font-semibold"><td class="px-3 py-2">{{ __('vehicle_costs.all_vehicles') }}</td>@foreach ([...$costs, 'cost', ...($sees ? ['income', 'left'] : [])] as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ Money::signed($sums[$c]) }}</td>@endforeach</tr></tfoot>
                @endif
            </table>
        </div>

        <div class="my-3 space-y-1 text-xs text-gray-500">
            @if ($loose > 0)<p class="text-amber-800">{{ __('vehicle_costs.loose', ['amount' => Money::show($loose)]) }}</p>@endif
            <p>{{ __('vehicle_costs.cost_note') }}</p>
            @if ($sees)<p>{{ __('vehicle_costs.income_note') }}</p>@endif
        </div>
        @include('vehicle_costs::partials.formats', ['url' => fn (string $f) => $here(['export' => $f])])
    @endif
</x-layouts.panel>
