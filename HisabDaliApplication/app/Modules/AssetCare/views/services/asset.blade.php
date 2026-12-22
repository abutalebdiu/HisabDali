{{-- M33.03 Everything about the services of one asset, with the cost (/panel/asset_services/asset/{id}). Needs $asset, $meters, $plans, $logs, $byYear, $byService, $total. Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Support\Words; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="$asset->name">
    <a href="{{ route('panel.asset_services.index') }}" class="btn-link !px-0">← {{ __('asset_care.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $asset->label() }}</h1><p class="text-sm text-gray-600">{{ __('asset_care.history_title') }}@allowed('core.asset.asset.view') · <a href="{{ route('panel.assets.show', $asset) }}" class="btn-link !px-0">{{ $asset->typeLabel() }}</a>@endallowed</p></div>
        @if ($asset->isActive() && Access::allows('core.asset.service.manage'))<a href="{{ route('panel.asset_services.create', ['asset' => $asset->getKey()]) }}" class="btn-primary">+ {{ __('asset_care.new') }}</a>@endif
    </div>
    @foreach (['reason', 'value', 'read_on', 'asset_id'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                @if ($plans->isEmpty())<p class="text-sm text-gray-500">{{ __('asset_care.none') }}</p>
                @else
                    <ul class="divide-y divide-gray-100">
                        @foreach ($plans as ['service' => $service, 'at' => $at])
                            <li class="flex items-start justify-between gap-3 py-2.5 text-sm">
                                <div class="min-w-0"><a href="{{ route('panel.asset_services.show', $service) }}" class="font-medium hover:underline">{{ $service->name }}</a><span class="block text-xs text-gray-500">{{ Words::every($service) }}</span>@if ($service->isActive())@foreach (Words::due($service, $at) as $line)<span class="block text-xs text-gray-700">{{ $line }}</span>@endforeach @endif</div>
                                @include('asset_care::partials.state', ['state' => $at['state']])
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section class="card" aria-labelledby="logs-title">
                <h2 id="logs-title" class="font-semibold">{{ __('asset_care.log.title') }}</h2>
                @if ($logs->isEmpty())<p class="mt-1 text-sm text-gray-500">{{ __('asset_care.log.none') }}</p>
                @else<ul class="divide-y divide-gray-100">@foreach ($logs as $log) @include('asset_care::partials.log', ['named' => true]) @endforeach</ul>{{ $logs->links() }}@endif
            </section>
        </div>
        <aside class="space-y-4">
            <section class="card" aria-labelledby="cost-title">
                <h2 id="cost-title" class="text-sm text-gray-500">{{ __('asset_care.log.total') }}</h2>
                <p class="text-2xl font-semibold">{{ Money::show($total) }}</p>
                @if ($total > 0)
                    <h3 class="mt-3 text-xs text-gray-500">{{ __('asset_care.log.by_year') }}</h3>
                    <dl class="grid grid-cols-2 gap-1 text-sm">@foreach ($byYear as $year => $paisa)<dt>{{ Display::digits((string) $year) }}</dt><dd class="text-right font-medium">{{ Money::show($paisa) }}</dd>@endforeach</dl>
                    <h3 class="mt-3 text-xs text-gray-500">{{ __('asset_care.log.by_service') }}</h3>
                    <dl class="grid grid-cols-2 gap-1 text-sm">@foreach ($plans as ['service' => $service]) @if (isset($byService[$service->getKey()]))<dt>{{ $service->name }}</dt><dd class="text-right font-medium">{{ Money::show($byService[$service->getKey()]) }}</dd>@endif @endforeach</dl>
                @endif
            </section>
            <section class="card" aria-labelledby="meter-title">
                <h2 id="meter-title" class="mb-1 font-semibold">{{ __('asset_care.reading.title') }}</h2>
                @include('asset_care::partials.meter')
                @if ($asset->isActive() && Access::allows('core.asset.service.record'))<div class="mt-3">@include('asset_care::partials.reading_form', ['kind' => array_key_first($meters) ?? \App\Modules\AssetCare\Support\AssetCareSettings::meterOf($asset) ?? 'hour', 'from' => 'asset', 'service' => null])</div>@endif
                <a href="{{ route('panel.asset_services.readings', ['asset' => $asset->getKey()]) }}" class="btn-link !px-0">{{ __('asset_care.readings_title') }}</a>
            </section>
            @include('asset_care::partials.holder')
        </aside>
    </div>
</x-layouts.panel>
