{{-- M33.03 Services that are due, coming and all (/panel/asset_services). Needs $rows, $counts, $tab, $assetId, $assets. Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Support\Words; use App\Support\Access\Access; use App\Support\Display; $records = Access::allows('core.asset.service.record'); @endphp
<x-layouts.panel :title="__('asset_care.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('asset_care.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('asset_care.intro') }}</p></div>
        @allowed('core.asset.service.manage')<a href="{{ route('panel.asset_services.create', array_filter(['asset' => $assetId])) }}" class="btn-primary">+ {{ __('asset_care.new') }}</a>@endallowed
    </div>
    @include('asset_care::partials.nav', ['at' => 'title'])

    <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('asset_care.title') }}">
        @foreach ($counts as $key => $count)
            @continue($key === 'stopped' && $count === 0 && $tab !== 'stopped')
            <a href="{{ route('panel.asset_services.index', array_filter(['tab' => $key, 'asset' => $assetId])) }}" @if ($key === $tab) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $tab, 'border-gray-200 bg-white text-gray-700' => $key !== $tab])>{{ __('asset_care.tabs.'.$key) }} ({{ Display::number($count) }})</a>
        @endforeach
    </nav>
    @if ($assets !== [])
        <form method="GET" action="{{ route('panel.asset_services.index') }}" class="mb-4 flex gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label for="asset" class="sr-only">{{ __('asset_care.fields.asset_id') }}</label>
            <select id="asset" name="asset" class="input max-w-xs"><option value="">{{ __('asset_care.all_assets') }}</option>@foreach ($assets as $id => $label)<option value="{{ $id }}" @selected($assetId === (string) $id)>{{ $label }}</option>@endforeach</select>
            <button type="submit" class="btn-secondary">{{ __('asset_care.show') }}</button>
        </form>
    @endif

    @if ($rows->isEmpty())
        <div class="card text-sm text-gray-600"><p>{{ __('asset_care.'.($counts['all'] + $counts['stopped'] === 0 ? 'none_yet' : 'none')) }}</p>@if ($assets === [])<p class="mt-2">{{ __('asset_care.no_assets') }} @allowed('core.asset.asset.create')<a href="{{ route('panel.assets.create') }}" class="btn-link">{{ __('asset_care.add_asset') }}</a>@endallowed</p>@endif</div>
    @else
        <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($rows as ['service' => $service, 'at' => $at])
                <li class="card flex flex-col !p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0"><a href="{{ route('panel.asset_services.show', $service) }}" class="font-semibold hover:underline">{{ $service->name }}</a><p class="truncate text-sm text-gray-600">{{ $service->asset->label() }}</p></div>
                        @include('asset_care::partials.state', ['state' => $at['state']])
                    </div>
                    <div class="mt-2 flex-1 text-sm text-gray-700">@foreach (Words::due($service, $at) as $line)<p>{{ $line }}</p>@endforeach @if ($service->party)<p class="text-xs text-gray-500">{{ $service->party->name }}</p>@endif</div>
                    @if ($records && $service->isActive())<a href="{{ route('panel.asset_services.done', $service) }}" class="btn-secondary mt-3 justify-center">{{ __('asset_care.actions.done') }}</a>@endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
