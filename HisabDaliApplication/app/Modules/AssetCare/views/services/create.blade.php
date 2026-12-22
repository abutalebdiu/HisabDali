{{-- M33.03 A new service plan: first the asset, then what and how often (/panel/asset_services/create). Needs $service, $asset, $assets, $suggestions, $picked, $meters, $parties. Added by hand (batch 21). --}}
<x-layouts.panel :title="__('asset_care.new')">
    <a href="{{ route('panel.asset_services.index') }}" class="btn-link !px-0">← {{ __('asset_care.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('asset_care.new') }}</h1>
    @if ($asset === null)
        @if ($assets === [])<div class="card max-w-3xl text-sm text-gray-600">{{ __('asset_care.no_assets') }} @allowed('core.asset.asset.create')<a href="{{ route('panel.assets.create') }}" class="btn-link">{{ __('asset_care.add_asset') }}</a>@endallowed</div>
        @else
            <form method="GET" action="{{ route('panel.asset_services.create') }}" class="card max-w-xl space-y-4">
                <x-form.select name="asset" :label="__('asset_care.pick_asset')" :options="$assets" required />
                <button type="submit" class="btn-primary">{{ __('asset_care.next') }}</button>
            </form>
        @endif
    @else
        <div class="grid gap-4 lg:grid-cols-3">
            <form method="POST" action="{{ route('panel.asset_services.store') }}" class="card space-y-4 lg:order-1 lg:col-span-2" novalidate>
                @csrf
                <input type="hidden" name="asset_id" value="{{ $asset->getKey() }}">
                <p class="text-sm"><span class="text-gray-500">{{ __('asset_care.fields.asset_id') }}:</span> <span class="font-medium">{{ $asset->label() }}</span> <a href="{{ route('panel.asset_services.create') }}" class="btn-link">{{ __('ui.edit') }}</a></p>
                @include('asset_care::services._form')
                <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            </form>
            <aside class="order-first space-y-4 lg:order-2">
                @if ($suggestions !== [])
                    <section class="card" aria-labelledby="suggest-title">
                        <h2 id="suggest-title" class="font-semibold">{{ __('asset_care.suggest_title') }}</h2>
                        <p class="mt-2 flex flex-wrap gap-2">@foreach ($suggestions as $key => $row)<a href="{{ route('panel.asset_services.create', ['asset' => $asset->getKey(), 'pick' => $key]) }}" @class(['rounded-full border px-3 py-1 text-sm', 'border-emerald-600 bg-emerald-50 text-emerald-800' => $picked && $service->name === $row['name'], 'border-gray-200 bg-white hover:bg-gray-50' => ! $picked || $service->name !== $row['name']])>{{ $row['name'] }}</a>@endforeach</p>
                        <p class="help">{{ __('asset_care.suggest_help') }}</p>
                    </section>
                @endif
                <section class="card"><h2 class="mb-1 font-semibold">{{ __('asset_care.reading.title') }}</h2>@include('asset_care::partials.meter')</section>
            </aside>
        </div>
    @endif
</x-layouts.panel>
