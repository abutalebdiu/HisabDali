{{-- M80.15 The figures of one poster: average (from the admin's number of opinions on), how many gave how many stars, how many are hidden. Needs $sum (AdRatingSum). Added by hand (batch 24). --}}
@php use App\Modules\Classifieds\Support\AdSettings; use App\Support\Display; $average = $sum->average(); $n = fn ($v) => Display::number($v); @endphp
<div class="text-sm">
    @if ($average !== null)
        <p class="flex items-baseline gap-2"><span class="text-3xl font-bold text-gray-900">{{ $average }}</span><span class="text-lg text-amber-500" aria-hidden="true">★</span><span class="text-gray-600">{{ __('ad_rating.count', ['count' => $n($sum->ratings)]) }}</span></p>
    @elseif ($sum->ratings > 0)
        <p class="font-medium text-gray-900">{{ __('ad_rating.count', ['count' => $n($sum->ratings)]) }}</p>
        <p class="text-gray-600">{{ __('ad_rating.too_few', ['count' => $n((int) AdSettings::get('rating_shown_from'))]) }}</p>
    @endif
    @if ($sum->ratings > 0)
        <ul class="mt-2 max-w-xs space-y-1">
            @foreach ([5, 4, 3, 2, 1] as $s)
                @php $have = $sum->{'s'.$s}; @endphp
                <li class="flex items-center gap-2 text-xs text-gray-600"><span class="w-8 whitespace-nowrap">{{ $n($s) }} <span aria-hidden="true" class="text-amber-500">★</span></span><span aria-hidden="true" class="h-2 flex-1 overflow-hidden rounded bg-gray-100"><span class="block h-full bg-amber-400" style="width: {{ (int) round($have * 100 / $sum->ratings) }}%"></span></span><span class="w-8 text-right">{{ $n($have) }}</span></li>
            @endforeach
        </ul>
    @endif
    @if ($sum->hidden > 0)<p class="mt-2 text-xs text-gray-600">{{ __('ad_rating.hidden_count', ['count' => $n($sum->hidden)]) }}</p>@endif
</div>
