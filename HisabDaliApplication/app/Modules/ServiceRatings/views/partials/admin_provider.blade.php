{{-- M81.12 On HisabDali's page of a provider: stars, what runs, and the way to its standing. Needs $provider. Added by hand (batch 24). --}}
@php use App\Modules\ServiceRatings\Support\Ratings; use App\Modules\ServiceRatings\Support\Standing; $steps = Standing::running((string) $provider->getKey()); @endphp
@allowed('admin.service_rating.view')
    <section @class(['card text-sm', 'border-amber-300 bg-amber-50' => $steps->isNotEmpty()])>
        <h2 class="font-semibold">{{ __('service_rating.admin.title') }}</h2>
        <p class="mt-1">@include('service_ratings::partials.short', ['figure' => Ratings::of($provider)])</p>
        @foreach ($steps as $step)<div class="mt-2">@include('service_ratings::partials.step')</div>@endforeach
        <a href="{{ route('admin.service_ratings.provider', $provider->getKey()) }}" class="mt-2 inline-block text-indigo-700 hover:underline">{{ __('service_rating.admin.to_provider') }}</a>
    </section>
@endallowed
