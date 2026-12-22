{{-- M33.04 Who has one asset and who had it (/panel/asset_holders/asset/{id}). Needs $asset, $current, $rows, $gone, $drivers. Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Support\Holders; use App\Support\Access\Access; $manages = $asset->isActive() && Access::allows('core.asset.holder.manage'); $past = $rows->filter(fn ($r) => ! $r->isOpen()); @endphp
<x-layouts.panel :title="$asset->name">
    <a href="{{ route('panel.asset_holders.index') }}" class="btn-link !px-0">← {{ __('asset_care.holders.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $asset->label() }}</h1>
    <p class="mb-4 text-sm text-gray-600">@allowed('core.asset.asset.view')<a href="{{ route('panel.assets.show', $asset) }}" class="btn-link !px-0">{{ $asset->typeLabel() }}</a>@else{{ $asset->typeLabel() }}@endallowed</p>
    <div class="max-w-3xl space-y-4">
        <section class="card" aria-labelledby="now-title">
            <h2 id="now-title" class="text-sm text-gray-500">{{ __('asset_care.fields.current') }}</h2>
            @if ($current)
                <p class="text-lg font-semibold"><a href="{{ route('panel.asset_holders.person', $current->personKey()) }}" class="hover:underline">{{ $current->personName() }}</a></p>
                <p class="text-sm text-gray-600">{{ __('asset_care.holders.'.($current->from_at->isFuture() ? 'from_later' : 'since'), ['time' => Holders::time($current->from_at)]) }}</p>
                @if ($gone !== [])<p class="mt-1 inline-block rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-800">{{ __('asset_care.holders.gone') }}</p>@endif
            @else<p>{{ __('asset_care.holders.nobody') }}</p>@endif
            @if ($drivers !== [])<p class="mt-1 text-sm text-amber-800">{{ __('asset_care.holders.drives', ['names' => implode(', ', $drivers)]) }}</p>@endif
            <p class="mt-3 flex flex-wrap gap-2">
                @if ($manages)
                    <a href="{{ route('panel.asset_holders.create', ['asset' => $asset->getKey()]) }}" class="btn-primary">{{ __('asset_care.holders.'.($current ? 'hand_over' : 'give')) }}</a>
                    @if ($current)<a href="{{ route('panel.asset_holders.back_form', $current) }}" class="btn-secondary">{{ __('asset_care.holders.take_back') }}</a>@endif
                @endif
                @if ($current)<a href="{{ route('panel.asset_holders.paper', $current) }}" class="btn-secondary">{{ __('asset_care.holders.slip') }}</a>@endif
            </p>
        </section>
        <section class="card" aria-labelledby="past-title">
            <h2 id="past-title" class="font-semibold">{{ __('asset_care.holders.history') }}</h2>
            @if ($past->isEmpty())<p class="mt-1 text-sm text-gray-500">{{ __('asset_care.holders.no_history') }}</p>
            @else<ul class="divide-y divide-gray-100">@foreach ($past as $row) @include('asset_care::holders._row', ['of' => 'asset']) @endforeach</ul>@endif
            {{ $rows->links() }}
        </section>
    </div>
</x-layouts.panel>
