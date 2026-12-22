{{-- M80.05 An ad that was on show and is sold, ended or over, with others like it. Its words, pictures and poster are not shown again. Needs $ad, $similar. Added by hand (batch 20). --}}
@php use App\Modules\Classifieds\Models\Ad; use App\Modules\Classifieds\Support\AdTree; $open = AdTree::pick($ad->category->key); @endphp
<x-layouts.market :title="__('ads_public.gone.title')" active="ads" :sample="false">
    @push('head')<meta name="robots" content="noindex, follow">@endpush
    <section class="rounded-2xl border border-gray-200 bg-white p-8 text-center shadow-sm">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('ads_public.gone.title') }}</h1>
        <p class="mt-2 break-words font-medium text-gray-700">{{ $ad->title }}</p>
        <p class="mt-1 text-gray-600">{{ __('ads_public.gone.'.($ad->state === Ad::SOLD ? 'sold' : 'over')) }}</p>
        <a href="{{ $open ? route('ads.category', $open->key) : route('ads.index') }}" class="btn-secondary mt-4 h-11">{{ __('ads_public.gone.back', ['category' => $open?->label() ?? __('market.ads.title')]) }}</a>
    </section>
    <section class="mt-8">
        @if ($similar->isEmpty())
            <p class="text-center text-gray-600">{{ __('ads_public.gone.none') }}</p>
        @else
            <h2 class="text-xl font-bold text-gray-900">{{ __('ads_public.gone.similar') }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                @foreach ($similar as $other)@include('classifieds::partials.card', ['ad' => $other])@endforeach
            </div>
        @endif
    </section>
</x-layouts.market>
