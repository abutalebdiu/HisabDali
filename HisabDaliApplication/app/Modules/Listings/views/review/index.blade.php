{{-- M15.12 Online products the admin looks at (/admin/online-products). Added by hand (batch 12). --}}
@php use App\Support\Display; @endphp
<x-layouts.admin :title="__('online_listings.review.title')">
    <h1 class="text-xl font-semibold">{{ __('online_listings.review.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('online_listings.review.intro') }}</p>

    @include('sellers::partials.status_tabs', ['route' => 'admin.listing_review.index', 'statuses' => __('online_listings.options.status'), 'status' => $status, 'counts' => $counts, 'keep' => ['q' => $search]])

    <form method="GET" action="{{ route('admin.listing_review.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $status }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('online_listings.review.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.listing_review.index', ['status' => $status]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($listings->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('online_listings.review.none') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr>
                    <th>{{ __('online_listings.singular') }}</th>
                    <th>{{ __('online_listings.review.seller') }}</th>
                    <th>{{ __('online_listings.fields.category_id') }}</th>
                    <th>{{ __('online_listings.review.sent') }}</th>
                    <th class="text-right">{{ __('ui.actions') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($listings as $listing)
                        @php $photo = $listing->photos->first(); @endphp
                        <tr>
                            <td><span class="flex items-center gap-3">
                                @if ($photo)<img src="{{ route('admin.listing_review.photo', [$listing->id, $photo->id, 'small']) }}" alt="" loading="lazy" class="h-12 w-12 rounded object-cover bg-gray-100">@endif
                                <span>{{ $listing->title() }}</span></span></td>
                            <td>{{ $listing->business?->name ?? '—' }}</td>
                            <td>{{ $listing->category?->optionLabel() }}</td>
                            <td>{{ $listing->submitted_at ? Display::digits($listing->submitted_at->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—' }}</td>
                            <td class="text-right whitespace-nowrap"><a href="{{ route('admin.listing_review.show', $listing->id) }}" class="btn-link !text-indigo-700">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $listings->links() }}</div>
    @endif
</x-layouts.admin>
