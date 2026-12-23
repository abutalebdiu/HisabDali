{{--
    PG-P29 সেবা / Services (M81.01, M81.05): search, the kinds with how many services each has, some services with the lowest price of
    the providers, how booking works, and the short form for what is not in the list. While the list is empty only the form stands here.
    Needs $categories, $counts, $popular, $from, $kinds, $district, $upazila. Added by hand (batch 22).
--}}
@php use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Support\Display; $some = $categories->isNotEmpty() && $counts->isNotEmpty(); $open = (bool) ServiceSettings::get('open'); @endphp
<x-layouts.market :title="__('market.services.title')" active="services">
    <section class="overflow-hidden rounded-3xl bg-gradient-to-br from-teal-600 to-cyan-700 px-6 py-8 text-white sm:px-10 sm:py-10">
        <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ __('market.services.hero_title') }}</h1>
        <p class="mt-3 max-w-2xl text-base text-teal-50 sm:text-lg">{{ $some ? __('market.services.hero_text') : __('site_messages.ask.intro') }}</p>
        @if ($some)
            <form method="GET" action="{{ route('search') }}" class="mt-5 flex max-w-xl gap-2" role="search">
                <input type="hidden" name="tab" value="services">
                <label for="service_q" class="sr-only">{{ __('services_public.search') }}</label>
                <input id="service_q" type="search" name="q" placeholder="{{ __('market.services.search_placeholder') }}" class="h-12 min-w-0 flex-1 rounded-xl border-0 px-4 text-gray-900">
                <button type="submit" class="h-12 whitespace-nowrap rounded-xl bg-white px-5 font-semibold text-teal-700 hover:bg-teal-50">{{ __('market.search.button') }}</button>
            </form>
        @endif
    </section>

    @if ($some)
        @unless ($open)<p class="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('services_public.shut_now') }}</p>@endunless
        <section class="mt-8">
            <h2 class="text-xl font-bold text-gray-900">{{ __('market.services.categories') }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($categories as $c)
                    <a href="{{ route('services.category', $c->slug) }}" class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-3 shadow-sm hover:border-teal-300 hover:shadow-md">
                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-teal-50 text-2xl" aria-hidden="true">{{ $c->icon }}</span>
                        <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium text-gray-900">{{ $c->label() }}</span><span class="block text-xs text-gray-500">{{ __('market.services.count', ['count' => Display::number($counts[$c->id] ?? 0)]) }}</span></span>
                    </a>
                @endforeach
            </div>
        </section>

        <section class="mt-10">
            <h2 class="text-xl font-bold text-gray-900">{{ __($popular['booked'] ? 'market.services.popular' : 'services_public.some') }}</h2>
            @if ($district !== null)<p class="mt-1 text-sm text-gray-600">{{ __('services_public.prices_here', ['place' => \App\Support\Site\SampleCatalog::t(\App\Support\Site\Locations::district($district))]) }}</p>@endif
            <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                @foreach ($popular['items'] as $item)@include('service_catalog::partials.card', ['here' => $district !== null])@endforeach
            </div>
        </section>

        <section class="mt-10 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
            <h2 class="text-xl font-bold text-gray-900">{{ __('market.services.how_title') }}</h2>
            <ol class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (__('market.services.how') as $i => $step)
                    <li class="flex gap-3">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white">{{ Display::number($i + 1) }}</span>
                        <span><span class="block font-semibold text-gray-900">{{ str_replace(':minutes', Display::number(ServiceSettings::get('confirm_minutes')), $step[0]) }}</span><span class="mt-0.5 block text-sm text-gray-600">{{ str_replace([':minutes', ':days'], [Display::number(ServiceSettings::get('confirm_minutes')), Display::number(ServiceSettings::get('warranty_days'))], $step[1]) }}</span></span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @include('site_messages::site.ask')
    @include('service_catalog::partials.links')
</x-layouts.market>
