{{-- M81.12 On a provider's page: the stars, how they are spread, the newest words and the way to all of them. Needs $provider. Added by hand (batch 24). --}}
@php
    use App\Modules\ServiceRatings\Support\RatingRules; use App\Modules\ServiceRatings\Support\Ratings;
    $id = (string) $provider->getKey(); $figure = Ratings::of($provider); $newest = Ratings::list($id, null, (int) RatingRules::get('on_page'));
@endphp
<section class="mt-6 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" id="ratings" aria-labelledby="ratings-title">
    <h2 id="ratings-title" class="text-lg font-bold text-gray-900">{{ __('service_rating.public.title') }}</h2>
    <div class="mt-3">@include('service_ratings::partials.spread', ['spread' => Ratings::spread($id), 'route' => ['services.provider.ratings', $provider->slug]])</div>
    <p class="mt-2 text-xs text-gray-500">{{ __('service_rating.public.who') }}</p>
    @if ($newest->isNotEmpty())
        <ul class="mt-3 divide-y divide-gray-100">@foreach ($newest as $rating)<li class="py-4">@include('service_ratings::partials.item')</li>@endforeach</ul>
        @if ($newest->hasMorePages())<p><a href="{{ route('services.provider.ratings', $provider->slug) }}" class="text-sm font-medium text-teal-700 hover:underline">{{ __('service_rating.public.all') }} →</a></p>@endif
    @endif
</section>
