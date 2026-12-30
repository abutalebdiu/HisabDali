{{--
    PG-P26 One ad (M80.05): pictures, price and what others ask, place (never the house), facts, description, who gives it,
    the ways to get in touch (AdChats), reporting (AdReview), safety, others like it. No number stands anywhere in this page.
    Data from AdController::show(). Added by hand (batch 20).
--}}
@php
    use App\Modules\Classifieds\Support\AdCatalog; use App\Support\Display;
    $url = route('ads.show', $ad->slug);
    $category = $ad->category;
    $many = $photos->count() > 1;
@endphp
<x-layouts.market :title="$ad->title" active="ads" :sample="false">
    @push('head')
        <meta name="description" content="{{ $about }}">
        <link rel="canonical" href="{{ $url }}">
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $ad->title }}">
        <meta property="og:description" content="{{ $about }}">
        <meta property="og:url" content="{{ $url }}">
        @if ($cover = AdCatalog::photo($ad, 'big'))<meta property="og:image" content="{{ $cover }}">@endif
    @endpush
    @if ($own)
        <p class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-violet-200 bg-violet-50 px-4 py-3 text-sm text-violet-900"><span>{{ __('ads_public.show.yours') }}</span> <a href="{{ route('account.ads') }}" class="font-semibold underline">{{ __('ads_public.show.yours_link') }}</a></p>
    @endif
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-violet-700" href="{{ route('ads.index') }}">{{ __('market.ads.title') }}</a><span aria-hidden="true">/</span>
        @foreach (array_filter([$category->parent, $category]) as $c)<a class="hover:text-violet-700" href="{{ route('ads.category', $c->key) }}">{{ $c->label() }}</a><span aria-hidden="true">/</span>@endforeach
        <span class="min-w-0 truncate text-gray-700" aria-current="page">{{ $ad->title }}</span>
    </nav>

    <div class="mt-4 grid gap-5 lg:grid-cols-3">
        <div class="min-w-0 space-y-5 lg:col-span-2">
            <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm" aria-label="{{ __('ads_public.show.photos') }}">
                {{-- Every big picture stands in one strip: swiped on a phone, moved with the arrow keys, or jumped to from the small ones. --}}
                <div class="relative">
                    <ul class="flex snap-x snap-mandatory overflow-x-auto scroll-smooth bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-500" @if ($many) tabindex="0" @endif>
                        @foreach ($photos as $photo)
                            <li id="photo-{{ $loop->iteration }}" class="w-full shrink-0 snap-center scroll-mt-40">
                                <a href="{{ route('ads.photo', [$photo, 'big']) }}" class="block"><img src="{{ route('ads.photo', [$photo, 'big']) }}" alt="{{ __('ads_public.show.photo_n', ['n' => Display::number($loop->iteration), 'title' => $ad->title]) }}" width="{{ $photo->width }}" height="{{ $photo->height }}" @if (! $loop->first) loading="lazy" @endif class="mx-auto h-72 w-auto max-w-full object-contain sm:h-96"></a>
                            </li>
                        @endforeach
                    </ul>
                    <span class="pointer-events-none absolute left-3 top-3 flex gap-2">
                        @if ($ad->onTop())<span class="rounded-full bg-amber-500 px-2.5 py-0.5 text-sm font-semibold text-white">{{ __('market.ads.top') }}</span>@endif
                        @if ($ad->has('urgent'))<span class="rounded-full bg-red-600 px-2.5 py-0.5 text-sm font-semibold text-white">{{ __('market.ads.urgent') }}</span>@endif
                        @include('safe_deals::partials.reserved')
                    </span>
                    @if ($many)<span class="pointer-events-none absolute bottom-3 right-3 rounded-full bg-black/60 px-2.5 py-0.5 text-sm text-white">{{ __('market.ads.photos', ['count' => Display::number($photos->count())]) }}</span>@endif
                </div>
                @if ($many)
                    <ul class="flex gap-2 overflow-x-auto p-3">
                        @foreach ($photos as $photo)
                            <li class="shrink-0"><a href="#photo-{{ $loop->iteration }}" class="block rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-500"><img src="{{ route('ads.photo', [$photo, 'small']) }}" alt="{{ __('ads_public.show.photo_open', ['n' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-16 w-20 rounded-lg border border-gray-200 object-cover"></a></li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium text-violet-700">{{ __('market.ads.kind_'.($ad->business_id ? 'business' : 'person')) }} · {{ $category->label() }}</p>
                <h1 class="mt-1 break-words text-2xl font-bold text-gray-900">{{ $ad->title }}</h1>
                <p class="mt-2 flex flex-wrap items-center gap-2"><span class="text-3xl font-bold text-emerald-700">{{ $ad->priceLabel() }}</span>
                    @if ($ad->negotiable)<span class="rounded bg-amber-50 px-2 py-0.5 text-sm font-medium text-amber-700">{{ __('site.shop.negotiable') }}</span>@endif
                    @if ($ad->exchange)<span class="rounded bg-sky-50 px-2 py-0.5 text-sm font-medium text-sky-800">{{ __('ads_public.card.exchange') }}</span>@endif</p>
                <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-600">
                    <span class="flex items-center gap-1">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-4 w-4 shrink-0']) {{ $ad->placeLabel() }}</span>
                    <span class="flex items-center gap-1">@include('site.partials.icon', ['name' => 'clock', 'class' => 'h-4 w-4 shrink-0']) {{ __('ads_public.show.given', ['age' => AdCatalog::age($ad)]) }}</span>
                    @if ($ad->condition)<span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ $ad->conditionLabel() }}</span>@endif
                </p>
                <div class="mt-4">@include('classifieds::partials.market')</div>
                @if ($facts = $ad->facts())
                    <h2 class="mt-5 font-semibold text-gray-900">{{ __('ads_public.show.details') }}</h2>
                    <dl class="mt-2 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                        @foreach ($facts as $fact)
                            <div class="flex justify-between gap-3 border-b border-gray-100 pb-2"><dt class="text-gray-500">{{ $fact['label'] }}</dt><dd class="min-w-0 break-words text-right font-medium text-gray-900">{{ $fact['value'] }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                <h2 class="mt-5 font-semibold text-gray-900">{{ __('market.ads.description') }}</h2>
                <p class="mt-2 whitespace-pre-line break-words text-gray-700">{{ $ad->description }}</p>
                @include('ad_writer::partials.words', ['for' => 'buyer'])
                <p class="mt-4 text-xs text-gray-500">{{ __('ads_public.show.number', ['number' => $ad->number]) }}</p>
            </section>
        </div>

        <aside class="min-w-0 space-y-4">
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="sr-only">{{ __('ads_public.seller.title') }}</h2>
                <div class="flex items-center gap-3">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-violet-100 text-lg font-bold text-violet-700" aria-hidden="true">{{ mb_substr($seller['name'], 0, 1) }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="break-words font-semibold text-gray-900">{{ $seller['name'] }} @if ($seller['verified'])@include('identity_checks::partials.mark')@endif</p>
                        <p class="break-words text-sm text-gray-600">{{ $seller['business'] ? __('ads_public.seller.business', ['name' => $seller['business']]) : __('ads_public.seller.person') }}</p>
                    </div>
                </div>
                <ul class="mt-3 space-y-1 text-sm text-gray-600">
                    @if ($seller['since'])<li>{{ __('ads_public.seller.since', ['year' => $seller['since']]) }}</li>@endif
                    @if ($seller['online'])<li>{{ __('ads_public.seller.online.'.$seller['online']) }}</li>@endif
                    @include('ad_ratings::partials.short', ['posterId' => $ad->user_id])
                    @include('ad_packages::partials.shop_link')
                    <li><a href="{{ $seller['url'] }}" class="font-medium text-violet-700 hover:underline">{{ __('ads_public.seller.all', ['count' => Display::number($seller['count'])]) }}</a></li>
                </ul>
                @include('service_catalog::partials.ad_booking', ['ad' => $ad])
                @if (! $own)
                    <div class="mt-4 border-t border-gray-100 pt-4">@include('ad_chats::partials.contact', ['ad' => $ad])</div>
                    @include('safe_deals::partials.ad_box')
                    <div class="mt-3">@include('ad_chats::partials.save', ['ad' => $ad])</div>
                @endif
            </section>

            @include('classifieds::partials.safety')

            <section class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('ads_public.show.share') }}</h2>
                <label for="ad_link" class="sr-only">{{ __('ads_public.show.share_link') }}</label>
                <input id="ad_link" type="text" readonly value="{{ $url }}" class="input mt-2 h-10">
                <div class="mt-2 flex flex-wrap gap-2 text-sm">
                    <button type="button" id="ad_share" hidden class="btn-secondary" data-title="{{ $ad->title }}" data-copied="{{ __('ads_public.show.copied') }}">{{ __('ads_public.show.share_button') }}</button>
                    <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($url) }}" target="_blank" rel="noopener noreferrer nofollow" class="btn-secondary">{{ __('ads_public.show.share_facebook') }}</a>
                </div>
            </section>
            @if (! $own)@include('ad_review::partials.report', ['ad' => $ad])@endif
        </aside>
    </div>

    @if ($similar->isNotEmpty())
        <section class="mt-10">
            <h2 class="text-xl font-bold text-gray-900">{{ __('market.ads.related') }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                @foreach ($similar as $other)@include('classifieds::partials.card', ['ad' => $other])@endforeach
            </div>
        </section>
    @endif
    {{-- Without this script the address stands there to be copied by hand. --}}
    <script>
        (() => {
            const button = document.getElementById('ad_share'), link = document.getElementById('ad_link');
            if (! navigator.share && ! navigator.clipboard) return;
            button.hidden = false;
            button.addEventListener('click', () => navigator.share
                ? navigator.share({ title: button.dataset.title, url: link.value }).catch(() => {})
                : navigator.clipboard.writeText(link.value).then(() => { button.textContent = button.dataset.copied; }).catch(() => link.select()));
        })();
    </script>
</x-layouts.market>
