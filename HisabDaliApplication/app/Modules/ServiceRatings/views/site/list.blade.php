{{-- M81.12 All ratings of a provider. Needs $provider, $stars (or null), $figure, $spread, $ratings. Added by hand (batch 24). --}}
@php use App\Support\Display; $title = __('service_rating.public.list_of', ['name' => $provider->name]); @endphp
<x-layouts.market :title="$title" active="services">
    <div class="mx-auto max-w-3xl space-y-5">
        <div>
            <a href="{{ route('services.provider', $provider->slug) }}" class="text-sm font-medium text-teal-700 hover:underline">← {{ $provider->name }}</a>
            <h1 class="mt-2 break-words text-2xl font-bold text-gray-900">{{ $title }}</h1>
        </div>
        <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">@include('service_ratings::partials.spread', ['route' => ['services.provider.ratings', $provider->slug]])<p class="mt-3 text-xs text-gray-500">{{ __('service_rating.public.who') }}</p></section>
        @if ($stars !== null)<p class="text-sm text-gray-700">{{ __('service_rating.public.only', ['stars' => Display::number($stars)]) }} <a href="{{ route('services.provider.ratings', $provider->slug) }}" class="font-medium text-teal-700 underline">{{ __('service_rating.public.all') }}</a></p>@endif
        <section class="rounded-2xl border border-gray-200 bg-white px-5 shadow-sm">
            @if ($ratings->isEmpty())<p class="py-6 text-sm text-gray-600">{{ __('service_rating.none') }}</p>@else<ul class="divide-y divide-gray-100">@foreach ($ratings as $rating)<li class="py-4">@include('service_ratings::partials.item')</li>@endforeach</ul>@endif
        </section>
        {{ $ratings->links() }}
    </div>
</x-layouts.market>
