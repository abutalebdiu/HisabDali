{{-- M80.15 On the page of one person's ads: their figures and the newest opinions. Needs $posterId. Added by hand (batch 24). --}}
@php use App\Modules\AdRatings\Support\AdRatings; use App\Modules\AdRatings\Support\AdRatingSums; use App\Support\Display; $sum = AdRatingSums::of((string) $posterId); $newest = $sum->ratings + $sum->hidden === 0 ? null : AdRatings::ofPerson((string) $posterId, 3); @endphp
@if ($newest !== null && App\Modules\Classifieds\Support\AdSettings::get('ratings_on'))
    <section id="opinions" class="mt-6 scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="font-semibold text-gray-900">{{ __('ad_rating.title') }}</h2>
        <div class="mt-3">@include('ad_ratings::partials.sum')</div>
        <ul class="mt-4 divide-y divide-gray-100 border-t border-gray-100">@foreach ($newest as $rating)<li class="py-4">@include('ad_ratings::partials.item')</li>@endforeach</ul>
        @if ($newest->hasMorePages())<a href="{{ route('ads.person.ratings', $posterId) }}" class="btn-secondary h-10">{{ __('ad_rating.see_all', ['count' => Display::number($newest->total())]) }}</a>@endif
        <p class="mt-3 text-xs text-gray-500">{{ __('ad_rating.only_dealt') }}</p>
    </section>
@endif
