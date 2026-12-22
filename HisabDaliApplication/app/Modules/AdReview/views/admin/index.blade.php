{{-- M80.07 The queue of personal ads (/admin/ads). Needs $ads, $tab, $counts, $late, $search, $category, $categories. Added by hand (batch 20). --}}
@php
    use App\Modules\AdReview\Support\AdFlags; use App\Modules\AdReview\Support\AdReviews; use App\Modules\Classifieds\Support\AdSettings; use App\Support\Display;
    $hours = Display::number((int) AdSettings::get('review_hours')); $locale = app()->getLocale() === 'en' ? 'en' : 'bn'; $first = $ads->currentPage() === 1 ? $ads->first() : null;
@endphp
<x-layouts.admin :title="__('ad_review.title')">
    @include('classifieds::partials.admin_nav', ['active' => 'ads'])
    <h1 class="text-xl font-semibold">{{ __('ad_review.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('ad_review.admin.intro', ['hours' => $hours]) }}</p>
    @if ($late > 0)<p class="mb-4 max-w-3xl rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="status">{{ __('ad_review.admin.late_count', ['count' => Display::number($late), 'hours' => $hours]) }}</p>@endif
    @include('sellers::partials.status_tabs', ['route' => 'admin.ads.index', 'statuses' => __('ad_review.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search, 'category' => $category?->getKey()]])

    <form method="GET" action="{{ route('admin.ads.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('classifieds.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <select name="category" class="input max-w-xs" aria-label="{{ __('classifieds.fields.category') }}">
            <option value="">{{ __('classifieds.admin.all_categories') }}</option>
            @foreach ($categories as $id => $name)<option value="{{ $id }}" @selected($category?->getKey() === $id)>{{ $name }}</option>@endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '' || $category)<a href="{{ route('admin.ads.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
        @if ($tab === 'review' && $first)<a href="{{ route('admin.ads.show', $first) }}" class="btn-primary">{{ __('ad_review.admin.open_next') }}</a>@endif
    </form>

    @if ($ads->isEmpty())
        <p class="card text-gray-600">{{ $search === '' && ! $category ? __('ad_review.admin.empty.'.($tab === 'review' ? 'review' : 'other')) : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('classifieds.fields.photos') }}</th><th>{{ __('classifieds.admin.number') }}</th><th>{{ __('classifieds.fields.category') }}</th><th>{{ __('classifieds.fields.price') }}</th><th>{{ __('classifieds.admin.poster') }}</th><th>{{ __('classifieds.admin.state') }}</th><th>{{ __('classifieds.admin.sent') }}</th><th>{{ __('classifieds.admin.marks') }}</th></tr></thead>
                <tbody>
                    @foreach ($ads as $ad)
                        <tr>
                            <td>@if ($photo = $ad->photos->first())<img src="{{ route('admin.ads.photo', [$ad, $photo, 'small']) }}" alt="" loading="lazy" class="h-12 w-16 rounded object-cover">@endif</td>
                            <td><a href="{{ route('admin.ads.show', $ad) }}" class="font-mono text-indigo-700 hover:underline">{{ $ad->number }}</a><span class="block max-w-xs break-words text-sm">{{ $ad->title }}</span></td>
                            <td>{{ $ad->category?->path() }}</td>
                            <td class="whitespace-nowrap">{{ $ad->priceLabel() }}</td>
                            <td>{{ $ad->user?->name }}@if ($ad->business)<span class="block text-xs text-gray-500">{{ $ad->business->name }}</span>@endif</td>
                            <td>@include('classifieds::partials.state')@if ($ad->held_at && $ad->state === 'live')<span class="mt-1 block text-xs text-red-700">{{ __('ad_review.desk.hidden') }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ AdReviews::day($ad->submitted_at, $locale) }}
                                @if ($ad->state === 'review')<span class="block text-xs {{ AdReviews::isLate($ad) ? 'font-semibold text-red-700' : 'text-gray-500' }}">{{ __('ad_review.admin.waits') }}: {{ AdReviews::waited($ad->submitted_at) }}@if (AdReviews::isLate($ad)) · {{ __('ad_review.admin.late') }}@endif</span>@endif</td>
                            <td class="text-xs text-amber-800">@if ($ad->is_repeated)<span class="block">{{ __('classifieds.admin.repeated') }}</span>@endif @if ($ad->check_word)<span class="block">{{ __('classifieds.admin.word', ['word' => $ad->check_word]) }}</span>@endif
                                @foreach (array_filter((array) $ad->flags, fn ($f) => ! in_array($f['key'] ?? '', ['word', 'photo_other'], true)) as $flag)<span class="block max-w-xs">{{ AdFlags::words($flag) }}</span>@endforeach</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $ads->links() }}</div>
    @endif
</x-layouts.admin>
