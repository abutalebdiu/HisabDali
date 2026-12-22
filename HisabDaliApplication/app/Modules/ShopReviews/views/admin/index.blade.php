{{-- M20.03 Reviews at HisabDali (/admin/reviews). Needs $reviews, $tab, $counts, $search. Added by hand (batch 17). --}}
@php use App\Support\Display; $day = fn ($at) => $at ? Display::date($at->copy()->timezone('Asia/Dhaka')) : '—'; @endphp
<x-layouts.admin :title="__('shop_review.admin.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('shop_review.admin.title') }}</h1>
        <a href="{{ route('admin.reviews.settings') }}" class="btn-secondary">{{ __('shop_review.settings.title') }}</a>
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('shop_review.admin.intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.reviews.index', 'statuses' => __('shop_review.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('admin.reviews.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('shop_review.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.reviews.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($reviews->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('shop_review.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('shop_review.admin.product') }}</th><th>{{ __('shop_review.admin.seller') }}</th><th>{{ __('shop_review.admin.review') }}</th><th>{{ __('shop_review.admin.day') }}</th><th>{{ __('shop_review.admin.state') }}</th></tr></thead>
                <tbody>
                    @foreach ($reviews as $review)
                        <tr>
                            <td><a href="{{ route('admin.reviews.show', $review->id) }}" class="text-indigo-700 hover:underline">{{ $review->line?->title() }}</a><span class="block font-mono text-xs text-gray-500">{{ $review->order?->number }}</span></td>
                            <td>{{ $review->business?->name }}</td>
                            <td class="max-w-sm">@include('shop_reviews::partials.stars', ['stars' => $review->stars])<span class="block break-words text-gray-700">{{ Illuminate\Support\Str::limit((string) $review->body, 120) }}</span></td>
                            <td class="whitespace-nowrap">{{ $day($review->written_at) }}</td>
                            <td>{{ $review->isHidden() ? __('shop_review.hidden_because', ['reason' => __('shop_review.reasons.'.$review->hidden_reason)]) : ($review->report_state ? __('shop_review.report_states.'.$review->report_state).' ('.__('shop_review.reasons.'.$review->report_reason).')' : __('shop_review.admin.shown')) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $reviews->links() }}</div>
    @endif
</x-layouts.admin>
