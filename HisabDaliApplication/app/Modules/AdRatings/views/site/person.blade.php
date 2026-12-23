{{-- M80.15 All opinions about one person who posts ads (/ads/u/{id}/opinions). Needs $name, $sum, $ratings, $user, $hasAds. Added by hand (batch 24). --}}
<x-layouts.market :title="__('ad_rating.of', ['name' => $name])" active="ads" :sample="false">
    @push('head')<meta name="robots" content="noindex, follow">@endpush
    <div class="mx-auto max-w-3xl space-y-5">
        <div>
            <a href="{{ $hasAds ? route('ads.person', $user) : route('ads.index') }}" class="text-sm font-medium text-violet-700 hover:underline">← {{ $hasAds ? __('ad_rating.all_ads') : __('market.ads.title') }}</a>
            <h1 class="mt-2 break-words text-2xl font-bold text-gray-900">{{ __('ad_rating.of', ['name' => $name]) }}</h1>
        </div>
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">@include('ad_ratings::partials.sum')<p class="mt-3 text-xs text-gray-500">{{ __('ad_rating.only_dealt') }} {{ __('ad_rating.never_deleted') }}</p></section>
        <section class="rounded-2xl border border-gray-200 bg-white px-6 shadow-sm"><ul class="divide-y divide-gray-100">@foreach ($ratings as $rating)<li class="py-4">@include('ad_ratings::partials.item')</li>@endforeach</ul></section>
        {{ $ratings->links() }}
    </div>
</x-layouts.market>
