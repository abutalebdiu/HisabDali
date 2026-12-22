{{-- M80.02 বিজ্ঞাপনের নিয়ম (/ads/rules). Added by hand (batch 19). --}}
<x-layouts.market :title="__('classifieds.rules.title')" active="ads" :sample="false">
    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('classifieds.rules.title') }}</h1>
        <section class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">@include('classifieds::partials.rules')</section>
        {{-- M80.08: what cannot be advertised, and the steps for the same ad again (batch 20). --}}
        @include('ad_review::partials.forbidden')
        <a href="{{ route('ads.create') }}" class="btn-primary mt-5 h-11 px-6">{{ __('classifieds.post.title') }}</a>
    </div>
</x-layouts.market>
