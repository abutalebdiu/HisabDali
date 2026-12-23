{{-- M37.06 Sums per vehicle or per driver (/panel/vehicle_incidents/sums). Needs $by, $rows (IncidentList::by), $totals, $filters, $vehicles, $drivers. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $keep = array_filter(array_diff_key($filters, ['q' => 1])); @endphp
<x-layouts.panel :title="__('vehicle_incidents.sums.title')">
    <a href="{{ route('panel.vehicle_incidents.index') }}" class="btn-link !px-0">← {{ __('vehicle_incidents.back') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('vehicle_incidents.sums.title') }}</h1>
    <div class="mb-3 flex flex-wrap gap-2 text-sm">
        @foreach (['vehicle', 'driver'] as $key)<a href="{{ route('panel.vehicle_incidents.sums', ['by' => $key] + $keep) }}" @if ($by === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-600 text-white' => $by === $key, 'border border-gray-200 bg-white text-gray-700' => $by !== $key])>{{ __('vehicle_incidents.sums.by.'.$key) }}</a>@endforeach
    </div>
    @include('vehicle_incidents::incidents._filters', ['action' => route('panel.vehicle_incidents.sums'), 'words' => false])
    @if ($rows === [])
        <p class="card text-gray-600">{{ __('vehicle_incidents.sums.none') }}</p>
    @else
        @include('vehicle_incidents::incidents._totals')
        <ul class="card divide-y divide-gray-100 p-0 text-sm">
            @foreach ($rows as $row)
                <li class="px-3 py-2.5 sm:px-4">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                        @if ($row['id'])<a href="{{ route('panel.vehicle_incidents.index', [$by => $row['id']] + $keep) }}" class="font-medium text-emerald-800 hover:underline">{{ $row['name'] }}</a>@else<span class="font-medium">{{ $row['name'] }}</span>@endif
                        <span class="font-semibold">{{ Money::show($row['cost']) }}</span>
                    </div>
                    <p class="text-gray-600">{{ __('vehicle_incidents.sums.accidents') }} {{ Display::number($row['accidents']) }}, {{ __('vehicle_incidents.sums.fines') }} {{ Display::number($row['fines']) }}@if ($row['share'] > 0) · {{ __('vehicle_incidents.sums.share') }} {{ Money::show($row['share']) }}@endif @if ($row['back'] > 0) · {{ __('vehicle_incidents.sums.back') }} {{ Money::show($row['back']) }}@endif · {{ __('vehicle_incidents.sums.own') }} {{ Money::show($row['own']) }}</p>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
