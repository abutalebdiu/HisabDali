{{--
    PG-P25 বিজ্ঞাপনের category / Ads in a category (M80.04): filters for
    district, condition and price (Bangla or English digits), sort, TOP ads
    first. Sample ads in MS1a.
--}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\Locations; @endphp

<x-layouts.market :title="C::t($category)" :query="$query" active="ads">
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-emerald-700" href="{{ route('ads.index') }}">{{ __('market.ads.title') }}</a><span aria-hidden="true">/</span>
        <span class="text-gray-700" aria-current="page">{{ C::t($category) }}</span>
    </nav>
    <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ $category['icon'] }} {{ C::t($category) }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('market.ads.found', ['count' => Display::number(count($ads))]) }}</p>
        </div>
        <a href="{{ route('ads.create', ['category' => $category['slug']]) }}" class="btn-primary h-10">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('market.ads.post_here') }}</a>
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-4">
        <aside class="lg:col-span-1">
            <form method="GET" action="{{ route('ads.category', $category['slug']) }}" class="space-y-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">@include('site.partials.icon', ['name' => 'filter', 'class' => 'h-4 w-4']) {{ __('market.filters.title') }}</h2>
                <div>
                    <label for="district" class="label">{{ __('market.filters.district') }}</label>
                    @include('site.partials.location-select', ['id' => 'district', 'selected' => $filters['district'], 'class' => 'input h-11'])
                </div>
                @if ($conditions)
                    <div>
                        <label for="condition" class="label">{{ __('market.filters.condition') }}</label>
                        <select id="condition" name="condition" class="input h-11">
                            <option value="">{{ __('market.filters.any') }}</option>
                            @foreach ($conditions as $c)
                                <option value="{{ $c }}" @selected($filters['condition'] === $c)>{{ __('market.conditions.'.$c) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label for="min" class="label">{{ __('market.filters.min') }}</label>
                        <input id="min" name="min" inputmode="numeric" value="{{ $filters['min'] !== null ? Display::number($filters['min']) : '' }}" placeholder="৳" class="input h-11">
                    </div>
                    <div>
                        <label for="max" class="label">{{ __('market.filters.max') }}</label>
                        <input id="max" name="max" inputmode="numeric" value="{{ $filters['max'] !== null ? Display::number($filters['max']) : '' }}" placeholder="৳" class="input h-11">
                    </div>
                </div>
                <p class="text-xs text-gray-500">{{ __('market.filters.digits') }}</p>
                <div>
                    <label for="sort" class="label">{{ __('market.filters.sort') }}</label>
                    <select id="sort" name="sort" class="input h-11">
                        @foreach (['new', 'price_low', 'price_high'] as $s)
                            <option value="{{ $s }}" @selected($filters['sort'] === $s)>{{ __('market.filters.sorts.'.$s) }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn-primary h-11 w-full justify-center">{{ __('market.filters.apply') }}</button>
            </form>
            <div class="mt-4 hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-sm lg:block">
                <h2 class="font-semibold text-gray-900">{{ __('market.ads.other_categories') }}</h2>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($categories as $c)
                        <li><a href="{{ route('ads.category', $c['slug']) }}" @class(['flex justify-between rounded-lg px-2 py-1.5', 'bg-emerald-50 font-medium text-emerald-800' => $c['slug'] === $category['slug'], 'text-gray-700 hover:bg-gray-50' => $c['slug'] !== $category['slug']])><span>{{ $c['icon'] }} {{ C::t($c) }}</span><span class="text-gray-400">{{ Display::number($counts[$c['slug']] ?? 0) }}</span></a></li>
                    @endforeach
                </ul>
            </div>
        </aside>
        <div class="lg:col-span-3">
            @if ($ads)
                <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                    @foreach ($ads as $ad)
                        @include('site.partials.ad-card', ['ad' => $ad])
                    @endforeach
                </div>
            @else
                <div class="rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center">
                    <p class="text-4xl" aria-hidden="true">{{ $category['icon'] }}</p>
                    <p class="mt-3 font-medium text-gray-900">{{ __('market.ads.empty') }}</p>
                    <a href="{{ route('ads.create', ['category' => $category['slug']]) }}" class="btn-primary mt-4 h-11">{{ __('market.ads.post_first') }}</a>
                </div>
            @endif
        </div>
    </div>
</x-layouts.market>
