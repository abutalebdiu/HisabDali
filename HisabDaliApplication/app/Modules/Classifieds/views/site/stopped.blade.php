{{-- M80.02 This person cannot post an ad now. Needs $why (classifieds.errors.*). Added by hand (batch 19). --}}
<x-layouts.market :title="__('classifieds.post.title')" active="ads" :sample="false">
    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('classifieds.post.title') }}</h1>
        <p class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-900" role="status">{{ __('classifieds.errors.'.$why) }}</p>
        {{-- M80.08 (batch 20): why, until when, how to object. --}}
        @if ($why === 'banned')<div class="mt-4">@include('ad_review::partials.mine_person')</div>@endif
        <p class="mt-4 flex flex-wrap gap-4 text-sm"><a href="{{ route('account.ads') }}" class="font-medium text-emerald-700 hover:underline">{{ __('classifieds.mine.title') }}</a> <a href="{{ route('ads.rules') }}" class="font-medium text-emerald-700 hover:underline">{{ __('classifieds.rules.read') }}</a></p>
    </div>
</x-layouts.market>
