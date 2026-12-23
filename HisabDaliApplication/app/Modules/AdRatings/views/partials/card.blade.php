{{-- M80.15 "★ ৪.৬ (১২)" of the poster on a card; nothing while too few wrote. Needs $ad with posterStars loaded (AdCatalog::WITH). Added by hand (batch 24). --}}
@if (($average = $ad->posterStars?->average()) !== null)
    <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-900"><span class="sr-only">{{ __('ad_rating.poster_stars') }}</span><span aria-hidden="true">★</span> {{ $average }} ({{ App\Support\Display::number($ad->posterStars->ratings) }})</span>
@endif
