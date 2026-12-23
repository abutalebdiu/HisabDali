{{-- M40.03 The buses of one day (/panel/bus_sheets?day=). Needs what BusSheetController::index gives. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; use Carbon\CarbonImmutable; $at = CarbonImmutable::parse($day); @endphp
<x-layouts.panel :title="__('city_bus.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('city_bus.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('city_bus.intro') }}</p></div>
        @allowed('transport.city_bus.sheet.create')<a href="{{ route('panel.bus_sheets.create', ['day' => $day]) }}" class="btn-primary">+ {{ __('city_bus.new') }}</a>@endallowed
    </div>
    @include('city_bus::partials.nav', ['at' => 'day'])
    <form method="GET" action="{{ route('panel.bus_sheets.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <a href="{{ route('panel.bus_sheets.index', ['day' => $at->subDay()->toDateString()]) }}" class="btn-secondary">← {{ __('city_bus.day_before') }}</a>
        <input type="date" name="day" value="{{ $day }}" max="{{ $today }}" class="input !w-auto" aria-label="{{ __('city_bus.fields.day') }}"><button type="submit" class="btn-secondary">{{ __('city_bus.show_day') }}</button>
        @if ($day < $today)<a href="{{ route('panel.bus_sheets.index', ['day' => $at->addDay()->toDateString()]) }}" class="btn-secondary">{{ __('city_bus.day_after') }} →</a>@endif
    </form>
    @if ($missing !== [])<p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('city_bus.missing', ['day' => Display::date(CarbonImmutable::parse($yesterday)), 'buses' => implode(', ', $missing)]) }} <a href="{{ route('panel.bus_sheets.index', ['day' => $yesterday]) }}" class="font-medium underline">{{ __('city_bus.show_day') }}</a></p>@endif
    @if ($both !== [])<p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('city_bus.both', ['buses' => implode(', ', $both)]) }}</p>@endif

    @if ($buses->isEmpty())
        <div class="card"><p class="text-gray-600">{{ __('city_bus.no_bus') }}</p>@allowed('transport.vehicle.vehicle.manage')<a href="{{ route('panel.vehicles.create') }}" class="btn-secondary mt-3">{{ __('city_bus.add_vehicle') }}</a>@endallowed</div>
    @else
        <h2 class="mb-2 font-semibold">{{ Display::date($at) }}</h2>
        @if ($total['tickets'] + $total['costs'] > 0)<p class="mb-3 text-sm text-gray-700">{{ __('city_bus.sums.tickets') }} <strong>{{ Money::signed($total['tickets']) }}</strong> · {{ __('city_bus.sums.costs') }} {{ Money::signed($total['costs']) }} · {{ __('city_bus.sums.handed') }} <strong>{{ Money::signed($total['handed']) }}</strong></p>@endif
        <ul class="grid gap-3 md:grid-cols-2">
            @foreach ($buses as $bus)
                @php $of = $sheets->get((string) $bus->getKey(), collect()); @endphp
                <li class="card !p-4">
                    <p class="font-semibold">{{ Vehicles::label($bus) }}</p>
                    @forelse ($of as $sheet)
                        <div class="mt-2 border-t border-gray-100 pt-2">
                            <div class="mb-1 flex flex-wrap items-center justify-between gap-2 text-sm"><span>@include('city_bus::partials.state', ['state' => $sheet->state])@if ($sheet->shift !== 'full') {{ __('city_bus.shifts.'.$sheet->shift) }}@endif @if ($sheet->stood_reason) {{ __('city_bus.reasons.'.$sheet->stood_reason) }}@endif</span><a href="{{ route('panel.bus_sheets.show', $sheet) }}" class="btn-link !px-0">{{ __('city_bus.open_sheet') }} →</a></div>
                            @if ($sheet->state !== 'stood')
                                <p class="mb-1 text-xs text-gray-600">{{ implode(' · ', array_filter([$sheet->conductor?->name ?? $sheet->driver?->displayName(), $sums[$sheet->id]['rounds'] > 0 ? __('city_bus.sums.rounds', ['count' => Display::number($sums[$sheet->id]['rounds'])]) : null, $sums[$sheet->id]['count'] > 0 ? __('city_bus.sums.count', ['count' => Display::number($sums[$sheet->id]['count'])]) : null])) }}</p>
                                @include('city_bus::partials.sums', ['s' => $sums[$sheet->id]])
                            @endif
                        </div>
                    @empty
                        <p class="mt-1 text-sm text-gray-600">{{ __('city_bus.no_sheet') }}@if ($duty = $duties->get((string) $bus->getKey())) · {{ __('city_bus.fields.driver_id') }}: {{ $duty->map(fn ($d) => $d->driver->displayName())->unique()->implode(', ') }}@endif</p>
                        @if ($writes && $bus->isActive())@allowed('transport.city_bus.sheet.create')<a href="{{ route('panel.bus_sheets.create', ['vehicle' => $bus->getKey(), 'day' => $day]) }}" class="btn-primary mt-3 w-full sm:w-auto">{{ __('city_bus.new') }}</a>@endallowed
                        @elseif (! $writes)<p class="help">{{ __('city_bus.too_far') }}</p>@endif
                    @endforelse
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
