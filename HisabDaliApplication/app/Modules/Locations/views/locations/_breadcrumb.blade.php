{{--
    M03 Locations: the path from the country down to this place
    (division → district → upazila → union → village). Added by hand.
    @include('locations::locations._breadcrumb', ['ancestors' => [...], 'here' => $place or null])
--}}
<nav aria-label="breadcrumb" class="text-sm text-gray-600">
    <ol class="flex flex-wrap items-center gap-1">
        <li><a href="{{ route('admin.locations.index') }}" class="text-indigo-700 hover:underline">{{ __('locations.country') }}</a></li>
        @foreach ($ancestors as $step)
            <li aria-hidden="true">›</li>
            <li><a href="{{ route('admin.locations.show', [$step->level(), $step->getKey()]) }}" class="text-indigo-700 hover:underline">{{ $step->label() }}</a></li>
        @endforeach
        @if ($here ?? null)
            <li aria-hidden="true">›</li>
            <li class="text-gray-900 font-medium" aria-current="page">{{ $here->label() }}</li>
        @endif
    </ol>
</nav>
