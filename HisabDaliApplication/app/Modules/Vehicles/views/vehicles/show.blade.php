{{--
    M37.01 One vehicle (/panel/vehicles/{id}): facts, who drives it, papers,
    services and holder (parts of M33), profit. Engine and chassis number
    only with transport.vehicle.vehicle.manage. Needs $vehicle, $detail,
    $seesDuties, $duties, $today, $warnings, $papers, $double.
    Added by hand (batch 21).
--}}
@php
    use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display;
    $label = Vehicles::label($vehicle);
    $facts = array_filter([
        'brand' => trim($detail->brand.' '.$detail->model), 'made_year' => $detail->made_year ? Display::number($detail->made_year) : null, 'colour' => $detail->colour,
        'fuel' => $detail->fuel ? __('vehicles.fuels.'.$detail->fuel) : null, 'seats' => $detail->seats ? Display::number($detail->seats) : null, 'load_kg' => $detail->load_kg ? Display::number($detail->load_kg) : null,
        'route' => $detail->route, 'stand' => $detail->stand, 'purchase_date' => $vehicle->purchase_date ? Display::date($vehicle->purchase_date) : null,
        'purchase_cost' => $vehicle->purchase_cost_paisa !== null && \App\Support\Access\Access::allows('core.asset.asset.view') ? Display::money($vehicle->purchase_cost_paisa / 100) : null, 'notes' => $vehicle->notes,
    ]);
@endphp
<x-layouts.panel :title="$label">
    <a href="{{ route('panel.vehicles.index') }}" class="btn-link !px-0">← {{ __('vehicles.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">{{ $label }}</h1>
            <p class="text-sm text-gray-600">{{ $vehicle->code }} · {{ Vehicles::kindLabel(Vehicles::kindOf($vehicle)) }}@if ($vehicle->name !== $label) · {{ $vehicle->name }}@endif @if (! $vehicle->isOwn()) · {{ $vehicle->ownerParty ? __('vehicles.hired_from', ['name' => $vehicle->ownerParty->name]) : __('vehicles.ownerships.hired') }}@endif</p>
        </div>
        @if ($vehicle->isActive())@allowed('transport.vehicle.vehicle.manage')<a href="{{ route('panel.vehicles.edit', $vehicle) }}" class="btn-primary">{{ __('ui.edit') }}</a>@endallowed @endif
    </div>
    @unless ($vehicle->isActive())<p class="mb-4 rounded-lg bg-gray-100 px-3 py-2 text-sm">{{ __('vehicles.closed') }} {{ __('assets.statuses.'.$vehicle->status) }}@if ($vehicle->status_on) · {{ Display::date($vehicle->status_on) }}@endif</p>@endunless
    @if ($double)<p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('vehicles.double_help') }}</p>@endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($seesDuties)
                <section class="card" aria-labelledby="duty-title">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <h2 id="duty-title" class="font-semibold">{{ __('vehicles.today') }}</h2>
                        @if ($vehicle->isActive())@allowed('transport.vehicle.duty.manage')<a href="{{ route('panel.vehicle_duties.create', ['asset_id' => $vehicle->getKey()]) }}" class="btn-secondary !py-1">{{ __('vehicles.give_driver') }}</a>@endallowed @endif
                    </div>
                    @forelse ($today as $duty)
                        <p class="text-sm">@allowed('transport.vehicle.driver.view')<a href="{{ route('panel.drivers.show', $duty->driver) }}" class="btn-link !px-0 font-medium">{{ $duty->driver->displayName() }}</a>@else<span class="font-medium">{{ $duty->driver->displayName() }}</span>@endallowed · {{ __('vehicle_duties.shifts.'.$duty->shift) }}</p>
                    @empty
                        <p class="text-sm text-gray-600">{{ __('vehicles.nobody') }}</p>
                    @endforelse
                    @if ($duties->isNotEmpty())
                        <div class="mt-3 border-t border-gray-100 pt-1">@include('drivers::partials.duty_list', ['duties' => $duties, 'warnings' => $warnings, 'show' => 'driver'])</div>
                    @endif
                </section>
            @endif

            <section class="card" aria-labelledby="papers">
                <div class="mb-1 flex flex-wrap items-center justify-between gap-2"><h2 id="papers" class="font-semibold">{{ __('vehicles.papers.title') }}</h2><a href="{{ route('panel.vehicle_papers.index') }}" class="btn-link !px-0 text-sm">{{ __('vehicles.papers.all') }}</a></div>
                @include('vehicles::partials.papers', ['papers' => $papers])
            </section>

            {{-- Batch 24: repairs and money (M37.05), accidents and fines (M37.06). --}}
            @includeIf('vehicle_costs::partials.vehicle', ['vehicle' => $vehicle])
            @includeIf('fuel_logs::partials.vehicle', ['vehicle' => $vehicle])
            @includeIf('vehicle_incidents::partials.vehicle', ['vehicle' => $vehicle])
            @if (view()->exists('asset_care::partials.services'))@include('asset_care::partials.services', ['asset' => $vehicle])@endif
            @if (view()->exists('asset_care::partials.holder'))@include('asset_care::partials.holder', ['asset' => $vehicle])@endif
            @include('documents::partials.attached', ['owner' => $vehicle])
        </div>

        <aside class="space-y-4">
            <section class="card" aria-labelledby="facts-title">
                <h2 id="facts-title" class="mb-3 font-semibold">{{ __('vehicles.parts.facts') }}</h2>
                <dl class="space-y-2 text-sm">
                    @foreach ($facts as $key => $value)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('vehicles.fields.'.$key) }}</dt><dd class="text-right font-medium">{{ $value }}</dd></div>@endforeach
                    @allowed('transport.vehicle.vehicle.manage')
                        @foreach (['engine_no', 'chassis_no'] as $key)@if ($detail->{$key})<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('vehicles.fields.'.$key) }}</dt><dd class="break-all text-right font-medium">{{ $detail->{$key} }}</dd></div>@endif @endforeach
                    @endallowed
                </dl>
            </section>
            @include('profit_loss::profit_loss.partials.asset_card', ['asset' => $vehicle])
            {{-- Batch 25 (M33.05) --}}
            @includeIf('depreciation::partials.asset', ['asset' => $vehicle])
            @allowed('core.asset.asset.view')<section class="card text-sm"><a href="{{ route('panel.assets.show', $vehicle) }}" class="btn-link !px-0">{{ __('vehicles.asset_page') }}</a><p class="help">{{ __('vehicles.asset_help') }}</p></section>@endallowed
        </aside>
    </div>
</x-layouts.panel>
