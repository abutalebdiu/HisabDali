{{-- M19.04 The seller's parcels at couriers (/panel/parcels). Needs $parcels, $tab, $counts, $search. Added by hand (batch 17). --}}
@php use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.panel :title="__('parcel.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('parcel.title') }}</h1>
        @allowed('commerce.seller.delivery.view')<a href="{{ route('panel.seller_couriers.index') }}" class="btn-secondary">{{ __('parcel.account.title') }}</a>@endallowed
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('parcel.intro') }} @allowed('commerce.seller.remit.view')<a href="{{ route('panel.cod_remits.index') }}" class="btn-link !px-0">{{ __('parcel.money') }}</a>@endallowed</p>
    @include('sellers::partials.status_tabs', ['route' => 'panel.parcels.index', 'statuses' => __('parcel.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('panel.parcels.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('parcel.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($parcels->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('parcel.empty') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($parcels as $parcel)
                <li class="card flex flex-wrap items-center gap-2 text-sm">
                    <span class="min-w-0 flex-1"><a href="{{ route('panel.parcels.show', $parcel) }}" class="btn-link !px-0 font-mono">{{ $parcel->order?->number }}</a> <span class="font-medium">{{ $parcel->courier->label() }}</span>@if ($parcel->shownNo()) <span class="font-mono text-gray-600">{{ $parcel->shownNo() }}</span>@endif
                        <span class="block text-gray-600">{{ $parcel->order?->buyer_name }}, {{ $parcel->order?->areaLabel() }} · {{ __('parcel.last_news', ['time' => $time($parcel->moved_at)]) }}</span></span>
                    @include('couriers::partials.state')
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $parcels->links() }}</div>
    @endif
</x-layouts.panel>
