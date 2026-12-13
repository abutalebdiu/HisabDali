{{--
    PG-P28 আমার বিজ্ঞাপন / My ads (M80.09): every ad the account posted with its
    state (in review, live, sold, expired), views, chats and days left; edit,
    mark as sold, renew. Ads last 60 days (M80 decision 5). Sample in MS1a.
--}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\SampleAds as A;
    $tone = ['live' => 'bg-emerald-50 text-emerald-700', 'review' => 'bg-sky-50 text-sky-700', 'sold' => 'bg-gray-100 text-gray-700', 'expired' => 'bg-amber-50 text-amber-800'];
@endphp

<x-layouts.site :title="__('market.mine.title')">
    @include('site.partials.page-head', ['heading' => __('market.mine.title'), 'intro' => __('market.mine.intro', ['days' => Display::number(A::LIFE_DAYS)]), 'parent' => [__('account.menu'), route('account.home')]])

    <section class="mx-auto max-w-4xl px-4 py-8">
        @if ($posted)
            <div class="mb-5 rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900" role="status">{{ __('market.mine.posted', ['title' => $posted]) }}</div>
        @endif
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-600">{{ __('market.mine.count', ['count' => Display::number(count($ads))]) }}</p>
            <a href="{{ route('ads.create') }}" class="btn-primary h-11 justify-center px-5">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('market.ads.post') }}</a>
        </div>

        <ul class="mt-4 space-y-3">
            @foreach ($ads as $ad)
                <li class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center">
                    <span class="grid h-16 w-16 shrink-0 place-items-center rounded-xl bg-violet-50 text-3xl" aria-hidden="true">{{ $ad['icon'] }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone[$ad['state']] }}">{{ __('market.mine.states.'.$ad['state']) }}</span>
                            <a href="{{ route('ads.show', $ad['slug']) }}" class="font-medium text-gray-900 hover:text-emerald-700">{{ C::t($ad['title']) }}</a>
                        </div>
                        <p class="mt-1 text-sm font-semibold text-emerald-700">{{ A::priceLabel($ad) }}</p>
                        <p class="mt-1 text-xs text-gray-500">
                            {{ __('market.mine.views', ['count' => Display::number($ad['views'])]) }} · {{ __('market.mine.chats', ['count' => Display::number($ad['chats'])]) }}
                            @if ($ad['state'] === 'live') · {{ __('market.mine.days_left', ['days' => Display::number($ad['days_left'])]) }}@endif
                            @if ($ad['state'] === 'review') · {{ __('market.mine.review_note') }}@endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2 text-sm">
                        @if (in_array($ad['state'], ['live', 'review'], true))
                            <a href="{{ route('ads.create', ['category' => $ad['category']]) }}" class="rounded-lg border border-gray-300 px-3 py-2 font-medium text-gray-700 hover:bg-gray-50">{{ __('market.mine.edit') }}</a>
                        @endif
                        @if ($ad['state'] === 'live')
                            <button type="button" class="inline-flex h-10 items-center justify-center whitespace-nowrap rounded-lg border border-gray-300 px-3 py-2 font-medium text-gray-700 hover:bg-gray-50">{{ __('market.mine.mark_sold') }}</button>
                        @endif
                        @if ($ad['state'] === 'expired')
                            <button type="button" class="inline-flex h-10 items-center justify-center whitespace-nowrap rounded-lg bg-emerald-600 px-3 py-2 font-medium text-white hover:bg-emerald-700">{{ __('market.mine.renew') }}</button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        <p class="mt-5 text-xs text-gray-500">{{ __('market.mine.note') }}</p>
    </section>
</x-layouts.site>
