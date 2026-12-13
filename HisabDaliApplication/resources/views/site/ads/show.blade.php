{{--
    PG-P26 একটা বিজ্ঞাপন / One ad (M80.05): photos, price, details for
    its category, description, who posted it; call (number only for
    signed-in people), chat, offer a price, save, report; safety tips.
    Sample in MS1a: buttons go nowhere live yet.
--}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\SampleAds as A; @endphp

<x-layouts.market :title="C::t($ad['title'])" active="ads">
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-emerald-700" href="{{ route('ads.index') }}">{{ __('market.ads.title') }}</a><span aria-hidden="true">/</span>
        <a class="hover:text-emerald-700" href="{{ route('ads.category', $category['slug']) }}">{{ C::t($category) }}</a><span aria-hidden="true">/</span>
        <span class="min-w-0 truncate text-gray-700" aria-current="page">{{ C::t($ad['title']) }}</span>
    </nav>

    <div class="mt-4 grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                <div class="relative grid h-64 place-items-center bg-gradient-to-br from-violet-50 to-fuchsia-50 text-8xl sm:h-80" aria-hidden="true">
                    {{ $ad['icon'] }}
                    @if ($ad['top'])<span class="absolute left-3 top-3 rounded-full bg-amber-500 px-2.5 py-0.5 text-sm font-semibold text-white">{{ __('market.ads.top') }}</span>@endif
                    <span class="absolute bottom-3 right-3 rounded-full bg-black/60 px-2.5 py-0.5 text-sm text-white">📷 {{ __('market.ads.photos', ['count' => Display::number($ad['photos'])]) }}</span>
                </div>
                <div class="flex gap-2 overflow-x-auto p-3">
                    @foreach (range(0, min($ad['photos'], 6) - 1) as $i)
                        <span @class(['grid h-14 w-16 shrink-0 place-items-center rounded-lg bg-violet-50 text-2xl', 'ring-2 ring-emerald-500' => $i === 0]) aria-hidden="true">{{ $ad['icon'] }}</span>
                    @endforeach
                </div>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-violet-700">{{ __('market.ads.kind_'.$ad['poster_kind']) }} · {{ C::t($category) }}</p>
                <h1 class="mt-1 text-2xl font-bold text-gray-900">{{ C::t($ad['title']) }}</h1>
                <p class="mt-2 flex flex-wrap items-center gap-2"><span class="text-3xl font-bold text-emerald-700">{{ A::priceLabel($ad) }}</span>@if ($ad['negotiable'])<span class="rounded bg-amber-50 px-2 py-0.5 text-sm font-medium text-amber-700">{{ __('site.shop.negotiable') }}</span>@endif</p>
                <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-500">
                    <span class="flex items-center gap-1">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-4 w-4']) {{ C::t($ad['area']) }}, {{ C::t($ad['district_name']) }}</span>
                    <span class="flex items-center gap-1">@include('site.partials.icon', ['name' => 'clock', 'class' => 'h-4 w-4']) {{ A::age($ad['days']) }}</span>
                    @if ($ad['condition'])<span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ __('market.conditions.'.$ad['condition']) }}</span>@endif
                </p>

                <dl class="mt-5 grid gap-x-6 gap-y-3 border-t border-gray-100 pt-4 text-sm sm:grid-cols-2">
                    @foreach ($ad['details'] as $d)
                        <div class="flex justify-between gap-3 border-b border-gray-50 pb-2"><dt class="text-gray-500">{{ C::t($d['label']) }}</dt><dd class="text-right font-medium text-gray-900">{{ C::t($d['value']) }}</dd></div>
                    @endforeach
                </dl>

                <h2 class="mt-5 font-semibold text-gray-900">{{ __('market.ads.description') }}</h2>
                <p class="mt-2 whitespace-pre-line text-gray-700">{{ C::t($ad['description']) }}</p>
            </section>
        </div>

        <aside class="space-y-4">
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-3">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-violet-100 text-lg font-bold text-violet-700">{{ mb_substr(C::t($ad['poster']), 0, 1) }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold text-gray-900">{{ C::t($ad['poster']) }}</p>
                        <p class="text-xs text-gray-500">{{ __('market.ads.member_since', ['year' => Display::digits((string) $ad['since'])]) }}</p>
                    </div>
                </div>
                @if ($ad['verified'])<p class="mt-3 inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">✔ {{ __('market.ads.verified_long') }}</p>@endif

                <div class="mt-4 space-y-2">
                    @if ($signedIn)
                        <p class="rounded-lg bg-gray-50 px-3 py-2 text-center text-lg font-bold tracking-wide text-gray-900">@include('site.partials.icon', ['name' => 'call', 'class' => 'mr-1 inline h-5 w-5 text-emerald-600']){{ Display::digits('01XXX-XXXXXX') }}</p>
                    @else
                        <a href="{{ route('login') }}" class="btn-primary h-11 w-full justify-center">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('market.ads.show_number') }}</a>
                    @endif
                    <a href="{{ route('login') }}" class="btn-secondary h-11 w-full justify-center">@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-4 w-4']) {{ __('market.ads.chat') }}</a>
                    <a href="{{ route('login') }}" class="btn-secondary h-11 w-full justify-center">@include('site.partials.icon', ['name' => 'cash', 'class' => 'h-4 w-4']) {{ __('market.ads.offer') }}</a>
                </div>
                <p class="mt-3 text-xs text-gray-500">{{ __('market.ads.number_note') }}</p>
                <div class="mt-4 flex justify-between border-t border-gray-100 pt-3 text-sm">
                    <a href="{{ route('login') }}" class="flex items-center gap-1 text-gray-600 hover:text-rose-600">@include('site.partials.icon', ['name' => 'heart', 'class' => 'h-4 w-4']) {{ __('market.ads.save') }}</a>
                    <a href="{{ route('login') }}" class="flex items-center gap-1 text-gray-600 hover:text-red-600">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-4 w-4']) {{ __('market.ads.report') }}</a>
                </div>
            </section>

            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-4">
                <h2 class="flex items-center gap-2 font-semibold text-amber-900">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5']) {{ __('market.safety.title') }}</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-amber-900">
                    @foreach (__('market.safety.tips') as $tip)<li>{{ $tip }}</li>@endforeach
                </ul>
            </section>
        </aside>
    </div>

    @if ($related)
        <section class="mt-10">
            <h2 class="text-xl font-bold text-gray-900">{{ __('market.ads.related') }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                @foreach ($related as $r)
                    @include('site.partials.ad-card', ['ad' => $r])
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.market>
