{{-- M33.04 Who has what now, and what is with nobody (/panel/asset_holders). Needs $free, $types, $type, $search, $counts, $rows, $gone, $assets. Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Support\Holders; use App\Support\Access\Access; use App\Support\Display; $manages = Access::allows('core.asset.holder.manage'); @endphp
<x-layouts.panel :title="__('asset_care.holders.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('asset_care.holders.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('asset_care.holders.intro') }}</p></div>
        @if ($manages)<a href="{{ route('panel.asset_holders.create') }}" class="btn-primary">{{ __('asset_care.holders.give') }}</a>@endif
    </div>
    @include('asset_care::partials.nav', ['at' => 'holders.title'])
    <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('asset_care.holders.title') }}">
        @foreach (['held' => ! $free, 'free' => $free] as $key => $here)
            <a href="{{ route('panel.asset_holders.index', array_filter(['tab' => $key === 'free' ? 'free' : null, 'type' => $type])) }}" @if ($here) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $here, 'border-gray-200 bg-white text-gray-700' => ! $here])>{{ __('asset_care.holders.'.$key) }} ({{ Display::number($counts[$key]) }})</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('panel.asset_holders.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        @if ($free)<input type="hidden" name="tab" value="free">@endif
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('asset_care.holders.search') }}" aria-label="{{ __('asset_care.holders.search') }}" class="input max-w-xs">
        <label for="type" class="sr-only">{{ __('asset_care.slip.type') }}</label>
        <select id="type" name="type" class="input max-w-[10rem]"><option value="">{{ __('asset_care.holders.all_types') }}</option>@foreach ($types as $key => $label)<option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($free)
        @if ($assets->isEmpty())<p class="card text-sm text-gray-600">{{ __('asset_care.holders.none_free') }}</p>
        @else
            <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($assets as $asset)
                    <li class="card flex items-center justify-between gap-3 !p-4"><div class="min-w-0"><a href="{{ route('panel.asset_holders.asset', $asset) }}" class="font-semibold hover:underline">{{ $asset->label() }}</a><p class="text-xs text-gray-500">{{ $asset->typeLabel() }}</p></div>
                        @if ($manages)<a href="{{ route('panel.asset_holders.create', ['asset' => $asset->getKey()]) }}" class="btn-secondary shrink-0">{{ __('asset_care.holders.give') }}</a>@endif</li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $assets->links() }}</div>
        @endif
    @elseif ($rows->isEmpty())<p class="card text-sm text-gray-600">{{ __('asset_care.holders.none_held') }}</p>
    @else
        <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($rows as $row)
                <li class="card !p-4">
                    <a href="{{ route('panel.asset_holders.asset', $row->asset_id) }}" class="font-semibold hover:underline">{{ $row->asset->label() }}</a>
                    <p class="mt-1 text-sm"><a href="{{ route('panel.asset_holders.person', $row->personKey()) }}" class="font-medium text-emerald-800 hover:underline">{{ $row->personName() }}</a><span class="block text-xs text-gray-500">{{ __('asset_care.holders.'.($row->from_at->isFuture() ? 'from_later' : 'since'), ['time' => Holders::time($row->from_at)]) }}</span></p>
                    @isset($gone[(string) $row->getKey()])<p class="mt-1 inline-block rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-800">{{ __('asset_care.holders.gone') }}</p>@endisset
                    <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        @if ($manages)<a href="{{ route('panel.asset_holders.back_form', $row) }}" class="btn-link !px-0">{{ __('asset_care.holders.take_back') }}</a><a href="{{ route('panel.asset_holders.create', ['asset' => $row->asset_id]) }}" class="btn-link !px-0">{{ __('asset_care.holders.hand_over') }}</a>@endif
                        <a href="{{ route('panel.asset_holders.paper', $row) }}" class="btn-link !px-0">{{ __('asset_care.holders.slip') }}</a>
                    </p>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
