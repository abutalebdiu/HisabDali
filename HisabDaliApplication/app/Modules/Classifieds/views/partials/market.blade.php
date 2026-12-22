{{-- M80.04 The range of prices asked for things like this one; nothing while there are too few or the admin has it off. Needs $ad (also a draft). Added by hand (batch 20). --}}
@php use App\Modules\Classifieds\Support\AdMarket; use App\Support\Display; $range ??= AdMarket::range($ad); @endphp
@if ($range)
    <section id="market" class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
        <h3 class="font-semibold">{{ __('ads_public.market.title') }}</h3>
        <p class="mt-1"><span class="font-semibold">{{ __('ads_public.market.range', ['low' => AdMarket::taka($range['low']), 'high' => AdMarket::taka($range['high'])]) }}</span>, {{ __('ads_public.market.middle', ['middle' => AdMarket::taka($range['middle'])]) }}</p>
        <p class="mt-1 text-xs text-sky-800">{{ __('ads_public.market.of.'.$range['by'], ['count' => Display::number($range['count'])]) }}{{ app()->getLocale() === 'en' ? '.' : '।' }} {{ __('ads_public.market.note') }}</p>
        @if (! $ad->isDraft() && $ad->price_paisa !== null && $ad->price_paisa < $range['low'])<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ __('ads_public.market.low') }}</p>@endif
    </section>
@endif
