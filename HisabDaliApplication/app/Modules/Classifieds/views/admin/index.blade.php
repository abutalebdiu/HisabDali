{{-- M80.02 Personal ads that were sent (/admin/ads). Needs $ads, $tab, $counts, $search, $category, $categories. Added by hand (batch 19). --}}
@php use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.admin :title="__('classifieds.admin.title')">
    @include('classifieds::partials.admin_nav', ['active' => 'ads'])
    <h1 class="text-xl font-semibold">{{ __('classifieds.admin.title') }}</h1>
    <p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('classifieds.admin.intro') }}</p>
    <p class="mt-3 mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('classifieds.admin.no_approval_yet') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.ads.index', 'statuses' => __('classifieds.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search, 'category' => $category?->getKey()]])

    <form method="GET" action="{{ route('admin.ads.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('classifieds.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <select name="category" class="input max-w-xs" aria-label="{{ __('classifieds.fields.category') }}">
            <option value="">{{ __('classifieds.admin.all_categories') }}</option>
            @foreach ($categories as $id => $name)<option value="{{ $id }}" @selected($category?->getKey() === $id)>{{ $name }}</option>@endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '' || $category)<a href="{{ route('admin.ads.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($ads->isEmpty())
        <p class="card text-gray-600">{{ $search === '' && ! $category ? __('classifieds.admin.empty') : __('ui.no_match') }}</p>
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
                            <td>@include('classifieds::partials.state')</td>
                            <td class="whitespace-nowrap">{{ $time($ad->submitted_at) }}</td>
                            <td class="text-xs text-amber-800">@if ($ad->is_repeated)<span class="block">{{ __('classifieds.admin.repeated') }}</span>@endif @if ($ad->check_word)<span class="block">{{ __('classifieds.admin.word', ['word' => $ad->check_word]) }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $ads->links() }}</div>
    @endif
</x-layouts.admin>
