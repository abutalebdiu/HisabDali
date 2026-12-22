{{--
    M33.03 The services of one asset, for the page of an asset or a vehicle:

        @include('asset_care::partials.services', ['asset' => $asset])

    Shows nothing when the asset has no services by its type or the person
    may not see them. Added by hand (batch 21).
--}}
@php
    use App\Modules\AssetCare\Models\AssetService; use App\Modules\AssetCare\Support\AssetCareSettings; use App\Modules\AssetCare\Support\Readings; use App\Modules\AssetCare\Support\ServiceState; use App\Modules\AssetCare\Support\Words; use App\Support\Access\Access;
    $careSees = isset($asset) && $asset && AssetCareSettings::takesService($asset) && Access::allows('core.asset.service.view');
    if ($careSees) {
        $careMeters = Readings::of($asset);
        $carePlans = AssetService::query()->active()->where('asset_id', $asset->getKey())->orderBy('name')->get()->map(fn ($s) => ['service' => $s, 'at' => ServiceState::of($s, $careMeters)])->sort(fn ($a, $b) => ServiceState::compare($a['at'], $b['at']));
        $careRecords = Access::allows('core.asset.service.record') && $asset->isActive();
    }
@endphp
@if ($careSees)
    <section class="card" aria-labelledby="services-{{ $asset->getKey() }}">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="services-{{ $asset->getKey() }}" class="font-semibold">{{ __('asset_care.title') }}</h2>
            @if ($asset->isActive() && Access::allows('core.asset.service.manage'))<a href="{{ route('panel.asset_services.create', ['asset' => $asset->getKey()]) }}" class="btn-secondary !py-1.5 text-sm">+ {{ __('asset_care.actions.plan') }}</a>@endif
        </div>
        <div class="mt-2">@include('asset_care::partials.meter', ['meters' => $careMeters])</div>
        @if ($carePlans->isEmpty())<p class="mt-2 text-sm text-gray-500">{{ __('asset_care.none') }}</p>
        @else
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($carePlans as $row)
                    <li class="flex items-start justify-between gap-3 py-2.5">
                        <div class="min-w-0 text-sm"><a href="{{ route('panel.asset_services.show', $row['service']) }}" class="font-medium hover:underline">{{ $row['service']->name }}</a>@foreach (Words::due($row['service'], $row['at']) as $line)<span class="block text-xs text-gray-600">{{ $line }}</span>@endforeach</div>
                        <div class="flex shrink-0 flex-col items-end gap-1">@include('asset_care::partials.state', ['state' => $row['at']['state']])@if ($careRecords)<a href="{{ route('panel.asset_services.done', $row['service']) }}" class="btn-link !px-0 text-xs">{{ __('asset_care.actions.done') }}</a>@endif</div>
                    </li>
                @endforeach
            </ul>
        @endif
        <p class="mt-2 flex flex-wrap gap-x-4 text-sm"><a href="{{ route('panel.asset_services.asset', $asset) }}" class="btn-link !px-0">{{ __('asset_care.actions.history') }}</a>@if ($careRecords)<a href="{{ route('panel.asset_services.readings', ['asset' => $asset->getKey()]) }}" class="btn-link !px-0">{{ __('asset_care.actions.write_reading') }}</a>@endif</p>
    </section>
@endif
