{{-- PG-P30 সেবার category / Service category (M81.01): every service in one category, then the other categories. --}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; @endphp

<x-layouts.market :title="C::t($category)" active="services">
    <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.index') }}" class="hover:text-teal-700">{{ __('market.tabs.services') }}</a> › <span class="text-gray-800">{{ C::t($category) }}</span></nav>
    <h1 class="mt-2 flex items-center gap-2 text-2xl font-bold text-gray-900 sm:text-3xl"><span aria-hidden="true">{{ $category['icon'] }}</span> {{ C::t($category) }}</h1>
    @if ($samples)<p class="mt-1 text-gray-600">{{ __('market.services.count', ['count' => Display::number(count($services))]) }} · {{ __('market.services.pick_note') }}</p>@endif

    @if (! $samples)
        @include('site_messages::site.ask')
    @elseif ($services === [])
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ __('market.services.none_here') }}</p>
    @else
        <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
            @foreach ($services as $service)
                @include('site.partials.service-card', ['service' => $service])
            @endforeach
        </div>
    @endif

    <section class="mt-10">
        <h2 class="text-lg font-bold text-gray-900">{{ __('market.ads.other_categories') }}</h2>
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ($categories as $c)
                @if ($c['slug'] !== $category['slug'])<a href="{{ route('services.category', $c['slug']) }}" class="rounded-full border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-700 hover:border-teal-300">{{ $c['icon'] }} {{ C::t($c) }}</a>@endif
            @endforeach
        </div>
    </section>
</x-layouts.market>
