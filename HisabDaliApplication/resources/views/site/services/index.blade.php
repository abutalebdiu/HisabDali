{{--
    PG-P29 সেবা / Services home (M81.01, M81.05): categories from the one market list,
    popular services with "from" prices, and how booking works. The buyer
    picks the provider; the provider confirms within 30 minutes; pay after
    the work; warranty days set by admin. Opens in R3 (MS10), whole country.
--}}
@php use App\Support\Display; use App\Support\Site\SampleServices as S; @endphp

<x-layouts.market :title="__('market.services.title')" active="services">
    <section class="overflow-hidden rounded-3xl bg-gradient-to-br from-teal-600 to-cyan-700 px-6 py-8 text-white sm:px-10 sm:py-10">
        <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ __('market.services.hero_title') }}</h1>
        <p class="mt-3 max-w-2xl text-base text-teal-50 sm:text-lg">{{ $samples ? __('market.services.hero_text') : __('site_messages.ask.intro') }}</p>
        @if ($samples)
        <form method="GET" action="{{ route('search') }}" class="mt-5 flex max-w-xl gap-2" role="search">
            <input type="hidden" name="tab" value="services">
            <label for="service_q" class="sr-only">{{ __('market.search.label') }}</label>
            <input id="service_q" type="search" name="q" placeholder="{{ __('market.services.search_placeholder') }}" class="h-12 min-w-0 flex-1 rounded-xl border-0 px-4 text-gray-900">
            <button type="submit" class="h-12 whitespace-nowrap rounded-xl bg-white px-5 font-semibold text-teal-700 hover:bg-teal-50">{{ __('market.search.button') }}</button>
        </form>
        @endif
    </section>

    @include('site_messages::site.ask')
    @if ($samples)

    <section class="mt-8">
        <h2 class="text-xl font-bold text-gray-900">{{ __('market.services.categories') }}</h2>
        <div class="mt-4">
            @include('site.partials.category-tiles', ['list' => $categories, 'route' => 'services.category', 'counts' => $counts, 'countKey' => 'market.services.count'])
        </div>
    </section>

    <section class="mt-10">
        <h2 class="text-xl font-bold text-gray-900">{{ __('market.services.popular') }}</h2>
        <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
            @foreach ($popular as $service)
                @include('site.partials.service-card', ['service' => $service])
            @endforeach
        </div>
    </section>

    <section class="mt-10 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
        <h2 class="text-xl font-bold text-gray-900">{{ __('market.services.how_title') }}</h2>
        <ol class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (__('market.services.how') as $i => $step)
                <li class="flex gap-3">
                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white">{{ Display::number($i + 1) }}</span>
                    <span><span class="block font-semibold text-gray-900">{{ $step[0] }}</span><span class="mt-0.5 block text-sm text-gray-600">{{ str_replace([':minutes', ':days'], [Display::number(S::CONFIRM_MINUTES), Display::number(S::WARRANTY_DAYS)], $step[1]) }}</span></span>
                </li>
            @endforeach
        </ol>
    </section>

    @endif
    <section class="mt-6 flex flex-col items-start gap-3 rounded-2xl bg-teal-50 p-5 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="font-bold text-gray-900">{{ __('market.services.join_title') }}</h2>
            <p class="mt-1 text-sm text-gray-700">{{ __('market.services.join_text') }}</p>
        </div>
        <a href="{{ route('register') }}" class="inline-flex h-11 items-center whitespace-nowrap rounded-xl bg-teal-600 px-5 font-semibold text-white hover:bg-teal-700">{{ __('market.services.join') }}</a>
    </section>
</x-layouts.market>
