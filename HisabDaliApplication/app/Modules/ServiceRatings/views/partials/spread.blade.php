{{-- M81.12 The figures of a provider: average, how many gave how many stars. Needs $figure, $spread; $route ([name, slug]) for links to each number of stars. Added by hand (batch 24). --}}
@php use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Support\Display; $n = fn ($v) => Display::number($v); @endphp
<div class="text-sm">
    @if ($figure['avg'] !== null)
        <p class="flex items-baseline gap-2"><span class="text-3xl font-bold text-gray-900">{{ $n(number_format($figure['avg'], 1)) }}</span><span class="text-lg text-amber-500" aria-hidden="true">★</span><span class="text-gray-600">{{ __('service_rating.count', ['count' => $n($figure['count'])]) }}</span></p>
    @elseif ($figure['count'] > 0)
        <p class="font-medium text-gray-900">{{ __('service_rating.count', ['count' => $n($figure['count'])]) }}</p>
        <p class="text-gray-600">{{ __('service_rating.too_few', ['count' => $n((int) ServiceSettings::get('rating_shown_from'))]) }}</p>
    @else
        <p class="text-gray-600">{{ __('service_rating.none') }}</p>
    @endif
    @if ($figure['count'] > 0)
        <ul class="mt-2 max-w-xs space-y-1">
            @foreach ($spread as $s => $have)
                @php $tag = isset($route) && $have > 0 ? 'a' : 'span'; @endphp
                <li><{{ $tag }} @if ($tag === 'a') href="{{ route($route[0], [$route[1], 'stars' => $s]) }}" @endif class="flex items-center gap-2 text-xs text-gray-600"><span class="w-8 whitespace-nowrap">{{ $n($s) }} <span aria-hidden="true" class="text-amber-500">★</span></span><span aria-hidden="true" class="h-2 flex-1 overflow-hidden rounded bg-gray-100"><span class="block h-full bg-amber-400" style="width: {{ (int) round($have * 100 / $figure['count']) }}%"></span></span><span class="w-8 text-right">{{ $n($have) }}</span></{{ $tag }}></li>
            @endforeach
        </ul>
    @endif
</div>
