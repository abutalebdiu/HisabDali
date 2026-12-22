{{-- A sample ad (SampleAds), only while the shop's samples are on: what a page of an ad looks like, marked as a sample, with nobody to contact. Needs $ad, $category. Added by hand (batch 20, from the first page of MS1a). --}}
@php use App\Support\Site\SampleAds as A; use App\Support\Site\SampleCatalog as C; @endphp
<x-layouts.market :title="C::t($ad['title'])" active="ads" :sample="false">
    @push('head')<meta name="robots" content="noindex, follow">@endpush
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-violet-700" href="{{ route('ads.index') }}">{{ __('market.ads.title') }}</a><span aria-hidden="true">/</span>
        @if ($category)<a class="hover:text-violet-700" href="{{ route('ads.category', $category->key) }}">{{ $category->label() }}</a><span aria-hidden="true">/</span>@endif
        <span class="min-w-0 truncate text-gray-700" aria-current="page">{{ C::t($ad['title']) }}</span>
    </nav>
    <p class="mt-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">{{ __('ads_public.sample_long') }}</p>
    <div class="mt-4 grid gap-5 lg:grid-cols-3">
        <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm lg:col-span-2">
            <div class="grid h-64 place-items-center bg-gradient-to-br from-violet-50 to-fuchsia-50 text-8xl" aria-hidden="true">{{ $ad['icon'] }}</div>
            <div class="p-5">
                <h1 class="text-2xl font-bold text-gray-900">{{ C::t($ad['title']) }}</h1>
                <p class="mt-2 text-3xl font-bold text-emerald-700">{{ A::priceLabel($ad) }}</p>
                <p class="mt-2 text-sm text-gray-600">{{ C::t($ad['area']) }}, {{ C::t($ad['district_name']) }}</p>
                <dl class="mt-5 grid gap-x-6 gap-y-2 border-t border-gray-100 pt-4 text-sm sm:grid-cols-2">
                    @foreach ($ad['details'] as $d)
                        <div class="flex justify-between gap-3 border-b border-gray-100 pb-2"><dt class="text-gray-500">{{ C::t($d['label']) }}</dt><dd class="text-right font-medium text-gray-900">{{ C::t($d['value']) }}</dd></div>
                    @endforeach
                </dl>
                <h2 class="mt-5 font-semibold text-gray-900">{{ __('market.ads.description') }}</h2>
                <p class="mt-2 whitespace-pre-line text-gray-700">{{ C::t($ad['description']) }}</p>
            </div>
        </section>
        <aside class="space-y-4">
            @include('classifieds::partials.safety')
            <a href="{{ route('ads.create') }}" class="btn-primary h-11 w-full justify-center">{{ __('market.ads.post') }}</a>
        </aside>
    </div>
</x-layouts.market>
