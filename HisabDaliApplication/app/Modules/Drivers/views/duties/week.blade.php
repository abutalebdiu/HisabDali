{{--
    M37.03 A week, Saturday to Friday (/panel/vehicle_duties): vehicles by
    days as a table on a wide screen, one card per vehicle on a phone. Needs
    $vehicles, $byVehicle, $days, $from, $to, $today, $warnings.
    Added by hand (batch 21).
--}}
@php
    use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; use Carbon\CarbonImmutable;
    $head = collect($days)->mapWithKeys(fn ($d) => [$d => __('vehicle_duties.days.'.CarbonImmutable::parse($d)->dayOfWeek).' '.Display::digits(substr($d, 8))])->all();
@endphp
<x-layouts.panel :title="__('vehicle_duties.title')">
    @include('drivers::duties._head', ['view' => 'week'])
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-sm">
        <a href="{{ route('panel.vehicle_duties.index', ['from' => $from->subWeek()->toDateString()]) }}" class="btn-secondary !py-1.5">← {{ __('vehicle_duties.before') }}</a>
        <p class="font-medium">{{ __('vehicle_duties.week_of', ['from' => Display::date($from), 'to' => Display::date($to)]) }}@if (! in_array($today, $days, true)) · <a href="{{ route('panel.vehicle_duties.index') }}" class="btn-link !px-0">{{ __('vehicle_duties.this_week') }}</a>@endif</p>
        <a href="{{ route('panel.vehicle_duties.index', ['from' => $from->addWeek()->toDateString()]) }}" class="btn-secondary !py-1.5">{{ __('vehicle_duties.after') }} →</a>
    </div>
    @if ($warnings !== [])
        <section class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" aria-labelledby="warn-title"><h2 id="warn-title" class="font-semibold">{{ __('vehicle_duties.warnings') }}</h2><ul class="mt-1 list-disc ps-5">@foreach ($warnings as $warning)<li>{{ $warning }}</li>@endforeach</ul></section>
    @endif

    @if ($vehicles->isEmpty())
        <p class="card text-gray-600">{{ __('vehicle_duties.no_vehicles') }} @allowed('transport.vehicle.vehicle.manage')<a href="{{ route('panel.vehicles.create') }}" class="btn-link">{{ __('vehicles.new') }}</a>@endallowed</p>
    @else
        <div class="space-y-3 lg:hidden">
            @foreach ($vehicles as $vehicle)
                <section class="card !p-4"><h2 class="mb-1 font-semibold">{{ Vehicles::label($vehicle) }}</h2>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($days as $day)
                            <li @class(['flex gap-3 py-1.5', '-mx-2 rounded bg-emerald-50 px-2' => $day === $today])><span class="w-24 shrink-0 text-gray-600">{{ $head[$day] }}</span><span class="min-w-0">@include('drivers::duties._cell', ['duties' => $byVehicle[(string) $vehicle->getKey()][$day] ?? []])</span></li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
        <div class="card hidden overflow-x-auto p-0 lg:block">
            <table class="table">
                <thead><tr><th>{{ __('vehicle_duties.fields.asset_id') }}</th>@foreach ($days as $day)<th @class(['bg-emerald-50' => $day === $today])>{{ $head[$day] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($vehicles as $vehicle)
                        <tr class="align-top"><td class="font-medium">{{ Vehicles::label($vehicle) }}</td>@foreach ($days as $day)<td @class(['bg-emerald-50' => $day === $today])>@include('drivers::duties._cell', ['duties' => $byVehicle[(string) $vehicle->getKey()][$day] ?? []])</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $vehicles->links() }}</div>
    @endif
</x-layouts.panel>
