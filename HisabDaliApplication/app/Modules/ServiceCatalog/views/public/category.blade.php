{{-- PG-P30 সেবার ধরন / One kind of service (M81.01): its services with the lowest prices, then the other kinds. Needs $category, $categories, $items, $from, $kinds, $kind, $district, $upazila. Added by hand (batch 22). --}}
@php use App\Support\Display; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog; @endphp
<x-layouts.market :title="$category->label()" active="services">
    <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.index') }}" class="hover:text-teal-700">{{ __('market.tabs.services') }}</a> › <span class="text-gray-800">{{ $category->label() }}</span></nav>
    <h1 class="mt-2 flex items-center gap-2 text-2xl font-bold text-gray-900 sm:text-3xl"><span aria-hidden="true">{{ $category->icon }}</span> {{ $category->label() }}</h1>

    @if ($items->isEmpty())
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ __('market.services.none_here') }}</p>
        @include('site_messages::site.ask')
    @else
        <p class="mt-1 text-gray-600">{{ __('market.services.count', ['count' => Display::number($items->count())]) }} · {{ $district === null ? __('market.services.pick_note') : __('services_public.prices_here', ['place' => SampleCatalog::t(Locations::district($district))]) }}</p>
        <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
            @foreach ($items as $item)@include('service_catalog::partials.card', ['here' => $district !== null])@endforeach
        </div>
    @endif

    @if ($categories->count() > 1)
        <section class="mt-10">
            <h2 class="text-lg font-bold text-gray-900">{{ __('services_public.other_kinds') }}</h2>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($categories as $c)@continue ($c->is($category))<a href="{{ route('services.category', $c->slug) }}" class="rounded-full border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-700 hover:border-teal-300">{{ $c->icon }} {{ $c->label() }}</a>@endforeach
            </div>
        </section>
    @endif
    @include('service_catalog::partials.links')
</x-layouts.market>
