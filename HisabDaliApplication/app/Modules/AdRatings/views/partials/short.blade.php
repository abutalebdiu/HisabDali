{{-- M80.15 A line about the poster on the page of an ad: the average, or that few or none wrote yet. Needs $posterId. Added by hand (batch 24). --}}
@php use App\Modules\AdRatings\Support\AdRatingSums; use App\Modules\Classifieds\Support\AdSettings; use App\Support\Display; $stars = AdSettings::get('ratings_on') ? AdRatingSums::of((string) $posterId) : null; @endphp
@if ($stars)
    <li>
        @if ($stars->ratings + $stars->hidden === 0){{ __('ad_rating.none_yet') }}
        @else<a href="{{ route('ads.person.ratings', $posterId) }}" class="font-medium text-violet-700 hover:underline">@if ($stars->average() !== null)<span aria-hidden="true" class="text-amber-500">★</span> {{ $stars->average() }} @endif{{ __('ad_rating.count', ['count' => Display::number($stars->ratings)]) }}</a>@endif
    </li>
@endif
