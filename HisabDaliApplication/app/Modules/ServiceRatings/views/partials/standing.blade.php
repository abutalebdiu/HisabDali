{{-- M81.12 On the provider's pages: new bookings are paused or stopped, or training waits. Draws nothing when all is well. Needs $provider (or null). Added by hand (batch 24). --}}
@php $steps = ($provider ?? null) === null ? collect() : \App\Modules\ServiceRatings\Support\Standing::running((string) $provider->getKey()); @endphp
@foreach ($steps as $step)
    <div class="card mb-4 {{ $step->stops() ? 'border-red-300 bg-red-50' : 'border-amber-300 bg-amber-50' }} text-sm" role="status">
        <p class="font-semibold">{{ $step->stops() ? \App\Modules\ServiceRatings\Support\Standing::stopWords($step) : __('service_rating.standing.training') }}</p>
        <p class="mt-1 text-gray-700">{{ __('service_rating.standing.do.'.$step->kind) }} @if ($step->stops()){{ __('service_rating.standing.goes_on') }}@endif</p>
        @if ($step->note)<p class="mt-1 whitespace-pre-line break-words text-gray-700">HisabDali: {{ $step->note }}</p>@endif
        @unless ($here ?? false)<a href="{{ route('panel.service_ratings.index') }}" class="btn-link mt-1 inline-block !px-0">{{ __('service_rating.standing.see') }}</a>@endunless
    </div>
@endforeach
