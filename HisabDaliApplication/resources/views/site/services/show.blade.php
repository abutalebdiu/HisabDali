{{--
    PG-P31 সেবা ও সেবাদাতা / One service and its providers (M81.01, M81.05):
    what it includes and leaves out, time and warranty, then every provider
    who does it in the buyer's district with their own price, rating, jobs,
    verified and police clearance. The buyer sorts and picks; the platform
    never picks for them (owner, 13 December 2026).
--}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\SampleServices as S; @endphp

<x-layouts.market :title="C::t($service['name'])" active="services">
    <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.index') }}" class="hover:text-teal-700">{{ __('market.tabs.services') }}</a> › <a href="{{ route('services.category', $category['slug']) }}" class="hover:text-teal-700">{{ C::t($category) }}</a></nav>

    <div class="mt-3 grid gap-6 lg:grid-cols-3">
        <section class="lg:col-span-1">
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-3">
                    <span class="grid h-14 w-14 place-items-center rounded-2xl bg-teal-50 text-3xl" aria-hidden="true">{{ $service['icon'] }}</span>
                    <h1 class="text-xl font-bold text-gray-900 sm:text-2xl">{{ C::t($service['name']) }}</h1>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-xl bg-gray-50 p-3"><dt class="text-xs text-gray-500">{{ __('market.services.time') }}</dt><dd class="font-semibold text-gray-900">{{ __('market.services.minutes', ['count' => Display::number($service['minutes'])]) }}</dd></div>
                    <div class="rounded-xl bg-gray-50 p-3"><dt class="text-xs text-gray-500">{{ __('market.services.warranty') }}</dt><dd class="font-semibold text-gray-900">{{ $service['warranty'] > 0 ? __('market.services.warranty_days', ['days' => Display::number($service['warranty'])]) : __('market.services.no_warranty') }}</dd></div>
                </dl>
                <h2 class="mt-4 text-sm font-semibold text-gray-900">{{ __('market.services.options') }}</h2>
                <ul class="mt-1 text-sm text-gray-700">
                    @foreach ($service['options'] as $o)<li>• {{ C::t($o) }}</li>@endforeach
                </ul>
                <h2 class="mt-4 text-sm font-semibold text-gray-900">{{ __('market.services.includes') }}</h2>
                <ul class="mt-1 space-y-1 text-sm text-gray-700">
                    @foreach ($service['includes'][app()->getLocale()] ?? $service['includes']['bn'] as $line)<li class="flex gap-2"><span class="text-emerald-600">✔</span> {{ $line }}</li>@endforeach
                </ul>
                <h2 class="mt-4 text-sm font-semibold text-gray-900">{{ __('market.services.excludes') }}</h2>
                <ul class="mt-1 space-y-1 text-sm text-gray-700">
                    @foreach ($service['excludes'][app()->getLocale()] ?? $service['excludes']['bn'] as $line)<li class="flex gap-2"><span class="text-red-500">✕</span> {{ $line }}</li>@endforeach
                </ul>
                @if ($service['price_type'] === 'visit_quote')
                    <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('market.services.quote_note') }}</p>
                @endif
            </div>
        </section>

        <section class="lg:col-span-2">
            <form method="GET" action="{{ route('services.show', $service['slug']) }}" class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-end">
                <div class="min-w-0 flex-1">
                    <label for="district" class="label">{{ __('market.services.your_district') }}</label>
                    @include('site.partials.location-select', ['id' => 'district', 'selected' => $district, 'placeholder' => __('market.services.all_districts'), 'class' => 'input h-11'])
                </div>
                <div>
                    <label for="sort" class="label">{{ __('market.filters.sort') }}</label>
                    <select id="sort" name="sort" class="input h-11 sm:w-52">
                        @foreach (['rating', 'price', 'jobs'] as $s)<option value="{{ $s }}" @selected($sort === $s)>{{ __('market.services.sorts.'.$s) }}</option>@endforeach
                    </select>
                </div>
                <button type="submit" class="btn-primary h-11 justify-center px-5">{{ __('market.filters.apply') }}</button>
            </form>

            <h2 class="mt-5 font-semibold text-gray-900">{{ __('market.services.providers_found', ['count' => Display::number(count($providers))]) }}</h2>
            @if ($providers === [])
                <p class="mt-3 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ __('market.services.no_providers') }}</p>
            @else
                <ul class="mt-3 space-y-3">
                    @foreach ($providers as $p)
                        <li class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                            <div class="flex items-start gap-3">
                                <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-teal-50 text-2xl" aria-hidden="true">{{ $p['icon'] }}</span>
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('services.provider', $p['slug']) }}" class="font-semibold text-gray-900 hover:text-teal-700">{{ C::t($p['name']) }}</a>
                                    <p class="text-xs text-gray-500">{{ __('market.services.kind_'.$p['kind']) }} · {{ C::t($p['areas']) }}, {{ C::t($p['district_name']) }}</p>
                                    <div class="mt-1.5">@include('site.partials.provider-badges', ['provider' => $p])</div>
                                </div>
                                <div class="text-right">
                                    <p class="font-bold text-teal-700">{{ S::priceLabel($service, $p) }}</p>
                                    <p class="text-xs text-gray-500">{{ __('market.services.next_slot', ['slot' => __('market.slots.'.$p['next_slot'])]) }}</p>
                                </div>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-3">
                                <p class="text-xs text-gray-600">
                                    @foreach ($service['options'] as $o)
                                        @isset($p['prices'][$service['slug']][$o['key']])
                                            <span class="mr-2 whitespace-nowrap">{{ C::t($o) }}: <b>{{ S::priceLabel($service, $p, $o['key']) }}</b></span>
                                        @endisset
                                    @endforeach
                                </p>
                                <a href="{{ route('services.book', [$service['slug'], 'provider' => $p['slug']]) }}" class="inline-flex h-10 items-center rounded-xl bg-teal-600 px-5 text-sm font-semibold text-white hover:bg-teal-700">{{ __('market.services.book') }}</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.market>
