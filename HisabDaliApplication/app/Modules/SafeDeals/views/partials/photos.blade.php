{{-- M80.18 Pictures of a deal. Needs $photos, $route and $number. Added by hand (batch 48). --}}
@if ($photos->isNotEmpty())
    <p class="mt-2 flex flex-wrap gap-2">
        @foreach ($photos as $photo)<a href="{{ route($route, [$number, $photo->id]) }}" target="_blank" rel="noopener"><img src="{{ route($route, [$number, $photo->id]) }}" alt="{{ __('safe_deals.photo_alt', ['n' => App\Support\Display::number($loop->iteration)]) }}" loading="lazy" class="h-20 w-20 rounded-lg border border-gray-200 object-cover"></a>@endforeach
    </p>
@endif
