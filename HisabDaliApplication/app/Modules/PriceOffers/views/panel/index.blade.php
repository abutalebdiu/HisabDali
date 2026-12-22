{{-- M16.05 Price offers of buyers (/panel/price_offers). Needs $offers, $tab, $counts, $search, $quotes (takes requests for several goods), $talks (products whose price can be talked about). Added by hand (batch 17). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('price_offer.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('price_offer.title') }}</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('price_offer.panel.intro') }}</p>
    @allowed('commerce.seller.offer.update')
    <section class="card mb-4 flex flex-wrap items-center gap-3 text-sm">
        <p class="min-w-0 flex-1">{{ __('price_offer.panel.talks', ['count' => Display::number($talks)]) }} {{ __('price_offer.panel.quotes_'.($quotes ? 'on' : 'off')) }}</p>
        <a href="{{ route('panel.online_listings.index') }}" class="btn-link">{{ __('panel.menu.online_listings') }}</a>
        <form method="POST" action="{{ route('panel.price_offers.quotes') }}">@csrf @method('PUT')<input type="hidden" name="on" value="{{ $quotes ? 0 : 1 }}"><button type="submit" class="btn-secondary">{{ __('price_offer.panel.turn_'.($quotes ? 'off' : 'on')) }}</button></form>
    </section>
    @endallowed
    @include('sellers::partials.status_tabs', ['route' => 'panel.price_offers.index', 'statuses' => __('price_offer.panel.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('panel.price_offers.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('price_offer.panel.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('panel.price_offers.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($offers->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('price_offer.panel.empty') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($offers as $offer)
                <li class="card flex flex-wrap items-center gap-2 text-sm">
                    <span class="min-w-0 flex-1"><a href="{{ route('panel.price_offers.show', $offer->number) }}" class="btn-link !px-0 font-medium">{{ $offer->title() }}</a>
                        <span class="block text-gray-600"><span class="font-mono">{{ $offer->number }}</span> · {{ $offer->person_name }}@if ($offer->areaLabel() !== ''), {{ $offer->areaLabel() }}@endif · {{ Display::digits($offer->opened_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</span></span>
                    @include('price_offers::partials.state')
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $offers->links() }}</div>
    @endif
</x-layouts.panel>
