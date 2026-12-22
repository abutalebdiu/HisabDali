{{-- M15.14 The seller's vehicles and big machines (/panel/big_listings). Added by hand (batch 17). --}}
@php
    use App\Modules\BigListings\Models\BigListing;
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Listings\Models\OnlineListing;
    use App\Support\Display;

    $total = array_sum($counts);
    $tabs = ['' => [__('big_listings.all'), $total]] + array_map(fn ($s) => [__('online_listings.options.status.'.$s), (int) ($counts[$s] ?? 0)], array_combine(OnlineListing::STATUSES, OnlineListing::STATUSES)) + ['sold' => [__('big_listings.sold'), $counts['sold']]];
@endphp
<x-layouts.panel :title="__('big_listings.title')">
    <div class="mb-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">{{ __('big_listings.title') }}</h1>
        @allowed('commerce.seller.listing.create')
        <a href="{{ route('panel.big_listings.create') }}" class="btn-primary">+ {{ __('ui.add_new', ['item' => __('big_listings.singular')]) }}</a>
        @endallowed
    </div>
    <p class="max-w-3xl text-sm text-gray-600">{{ __('big_listings.intro') }}</p>
    <p class="mt-1 mb-4 text-sm font-medium text-gray-700">{{ $fee === null ? __('big_listings.free_line') : __('big_listings.fee_line', ['amount' => Money::show($fee['paisa']), 'days' => Display::number($fee['days'])]) }}</p>

    @if ($why !== null)
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('sellers.not_publish.'.$why) }}
            @allowed('commerce.seller.profile.view')<a href="{{ route('panel.seller.show') }}" class="font-medium underline">{{ __('online_listings.seller_link') }}</a>@endallowed
        </p>
    @endif

    @allowed('commerce.seller.order.view')
    <p class="mb-4"><a href="{{ route('panel.viewings.index') }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'calendar', 'class' => 'h-4 w-4']) {{ __('big_listings.actions.viewings') }}</a></p>
    @endallowed

    @if ($total > 0)
        <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('online_listings.fields.status') }}">
            @foreach ($tabs as $key => [$label, $n])
                @if ($n > 0 || $key === '' || $status === $key)
                    <a href="{{ route('panel.big_listings.index', array_filter(['status' => $key, 'q' => $search])) }}" @if ($status === $key) aria-current="page" @endif
                       @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $status === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $status !== $key])>{{ $label }} ({{ Display::number($n) }})</a>
                @endif
            @endforeach
        </nav>
        <form method="GET" action="{{ route('panel.big_listings.index') }}" class="mb-4 flex gap-2" role="search">
            @if ($status !== '')<input type="hidden" name="status" value="{{ $status }}">@endif
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    @endif

    @if ($listings->isEmpty())
        <p class="card text-gray-600">{{ $total === 0 ? __('big_listings.empty') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-2">
            @foreach ($listings as $listing)
                @php $photo = $listing->photos->first(); $big = $listing->big; @endphp
                <li class="card !p-3 flex items-center gap-3">
                    @if ($photo)
                        <img src="{{ route('panel.online_listings.photos.show', [$listing, $photo, 'small']) }}" alt="" loading="lazy" class="h-14 w-14 shrink-0 rounded-lg bg-gray-100 object-cover">
                    @else
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-2xl" aria-hidden="true">{{ $big?->bigKind?->icon }}</span>
                    @endif
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('panel.big_listings.show', $listing) }}" class="font-medium text-gray-900 hover:underline">{{ $listing->title() }}</a>
                        <p class="text-xs text-gray-500">{{ collect([$big?->bigKind?->label(), $big?->brandName(), $big?->made_year ? Display::digits((string) $big->made_year) : null])->filter()->join(' · ') }}</p>
                        <p class="text-sm text-gray-700">{{ $big?->price_kind === BigListing::ASK ? __('big_listings.site.price_ask') : ($big?->price_paisa === null ? __('online_listings.no_price') : Money::show($big->price_paisa)) }}</p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1 text-right">
                        @if ($big?->isSold())<span class="inline-block whitespace-nowrap rounded-full bg-gray-800 px-2 py-0.5 text-xs font-medium text-white">{{ __('big_listings.sold') }}</span>
                        @else @include('listings::online_listings._status', ['listing' => $listing])@endif
                        <span class="text-xs text-gray-500">{{ __('big_listings.calls', ['count' => Display::number($big?->calls ?? 0)]) }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $listings->links() }}</div>
    @endif
</x-layouts.panel>
