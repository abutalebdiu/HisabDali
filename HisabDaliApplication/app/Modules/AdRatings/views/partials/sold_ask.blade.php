{{-- M80.15 On the page of a sold ad where nobody was named yet: to whom it was sold. Needs $ad. Added by hand (batch 24). --}}
@php use App\Modules\AdRatings\Support\AdRatingAsks; @endphp
@if ($ad->state === 'sold' && ! AdRatingAsks::isAsked($ad) && AdRatingAsks::people($ad) !== [])
    <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="font-semibold text-gray-900">{{ __('ad_rating.sold.title') }}</h2>
        <form method="POST" action="{{ route('account.ad_ratings.ask', $ad) }}" class="mt-3 space-y-3">
            @csrf
            @include('ad_ratings::partials.sold_buyer')
            <button type="submit" class="btn-primary h-11">{{ __('ad_rating.sold.button') }}</button>
        </form>
    </section>
@endif
