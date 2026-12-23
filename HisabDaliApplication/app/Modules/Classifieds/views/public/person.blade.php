{{-- M80.05 Everything one person has on show (/ads/u/{id}): since when they are here, when last, their ads. Never the number. Needs $ads (pages of Ad), $seller (AdCatalog::seller). Added by hand (batch 20). --}}
@php use App\Support\Display; $verified = App\Modules\IdentityChecks\Support\Identity::isVerified((string) $ads->first()?->user_id); @endphp
<x-layouts.market :title="__('ads_public.seller.page', ['name' => $seller['name']])" active="ads" :sample="false">
    @push('head')
        <link rel="canonical" href="{{ $seller['url'] }}">
        <meta name="robots" content="noindex, follow">
    @endpush
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-violet-700" href="{{ route('ads.index') }}">{{ __('market.ads.title') }}</a><span aria-hidden="true">/</span><span class="text-gray-700" aria-current="page">{{ $seller['name'] }}</span>
    </nav>
    <section class="mt-3 flex flex-wrap items-center gap-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <span class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-violet-100 text-xl font-bold text-violet-700" aria-hidden="true">{{ mb_substr($seller['name'], 0, 1) }}</span>
        <div class="min-w-0 flex-1">
            <h1 class="break-words text-xl font-bold text-gray-900">{{ $seller['name'] }} @if ($verified)@include('identity_checks::partials.mark')@endif</h1>
            <p class="text-sm text-gray-600">{{ collect([$seller['since'] ? __('ads_public.seller.since', ['year' => $seller['since']]) : null, $seller['online'] ? __('ads_public.seller.online.'.$seller['online']) : null])->filter()->join(' · ') }}</p>
            <p class="text-sm text-gray-600">{{ __('ads_public.seller.count', ['count' => Display::number($ads->total())]) }}</p>
        </div>
    </section>
    <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('ads_public.seller.'.($verified ? 'proved' : 'unproved')) }} <a href="{{ route('ads.safety') }}" class="font-medium underline">{{ __('ads_public.safety.title') }}</a></p>
    <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        @foreach ($ads as $ad)@include('classifieds::partials.card', ['ad' => $ad])@endforeach
    </div>
    @if ($ads->hasPages())<div class="mt-6">{{ $ads->links() }}</div>@endif
    @include('ad_ratings::partials.person', ['posterId' => $ads->first()?->user_id])
</x-layouts.market>
