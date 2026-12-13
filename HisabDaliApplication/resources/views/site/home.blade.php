{{-- PG-P01 Home: hero, all services, all business types, three steps, features, pricing teaser, app. --}}
@php use App\Support\Display; use App\Support\Site\SiteContent; @endphp

<x-layouts.site :title="__('site.home.title')">
    <section class="border-b border-gray-100 bg-gradient-to-b from-emerald-50 to-white">
        <div class="mx-auto max-w-6xl px-4 py-12 sm:py-20 flex flex-col gap-12 lg:flex-row lg:items-center">
            <div class="lg:flex-1">
                <span class="inline-flex w-fit items-center gap-2 rounded-full bg-white px-3 py-1 text-sm font-medium text-emerald-700 shadow-sm ring-1 ring-emerald-200">@include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-4 w-4']) {{ __('site.home.badge') }}</span>
                <h1 class="mt-5 text-4xl sm:text-5xl font-bold leading-tight tracking-tight text-gray-900">{{ __('site.home.hero_title') }}</h1>
                <p class="mt-5 text-lg leading-relaxed text-gray-600">{{ __('site.home.hero_text') }}</p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('register') }}" class="btn-primary h-12 justify-center whitespace-nowrap px-6 text-base">{{ __('site.home.cta_start') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
                    <a href="{{ route('site.pricing') }}" class="btn-secondary h-12 justify-center whitespace-nowrap px-6 text-base">{{ __('site.home.cta_pricing') }}</a>
                </div>
                <ul class="mt-6 flex flex-wrap gap-x-5 gap-y-2 text-sm text-gray-600">
                    @foreach (__('site.home.trust') as $point)
                        <li class="flex items-center gap-1.5 whitespace-nowrap"><span class="text-emerald-600">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4'])</span>{{ $point }}</li>
                    @endforeach
                </ul>
            </div>

            {{-- A picture of what the panel shows; the numbers are made up. --}}
            <div class="lg:flex-1" aria-hidden="true">
                <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-xl sm:p-6">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            @include('site.partials.icon-tile', ['emoji' => '🌾', 'size' => 'h-10 w-10'])
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-gray-900">{{ SiteContent::label(SiteContent::businessTypes()[0]) }}</p>
                                <p class="text-xs text-gray-500">{{ __('site.home.mock_title') }}</p>
                            </div>
                        </div>
                        <span class="shrink-0 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">{{ __('site.home.mock_badge') }}</span>
                    </div>
                    <div class="mt-5 grid grid-cols-3 gap-3">
                        @foreach ([[__('site.features.items.0.title'), 12500, 'text-emerald-700'], [__('site.features.items.2.title'), 4300, 'text-red-600'], [__('site.features.items.3.title'), 8200, 'text-amber-700']] as [$label, $amount, $color])
                            <div class="rounded-xl bg-gray-50 p-3">
                                <p class="truncate text-xs text-gray-500">{{ $label }}</p>
                                <p class="mt-1 text-base sm:text-lg font-bold {{ $color }}">৳{{ Display::number(number_format($amount)) }}</p>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-5 text-xs font-medium text-gray-500">{{ __('site.home.mock_chart') }}</p>
                    <div class="mt-2 flex h-28 items-end gap-2">
                        @foreach ([40, 65, 50, 80, 60, 90, 75] as $h)
                            <div class="flex-1 rounded-t-md bg-gradient-to-t from-emerald-600 to-emerald-400" style="height: {{ $h }}%"></div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="services" class="mx-auto max-w-6xl px-4 py-16">
        @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_services'), 'title' => __('site.home.services_title'), 'text' => __('site.home.services_text')])
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (__('site.home.services') as $group)
                @include('site.partials.service-group', ['group' => $group])
            @endforeach
        </div>
    </section>

    <section id="types" class="bg-gray-50">
        <div class="mx-auto max-w-6xl px-4 py-16">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_types'), 'title' => __('site.home.types_title'), 'text' => __('site.home.types_text')])
                <a href="{{ route('register') }}" class="btn-primary h-11 justify-center px-5 sm:shrink-0">{{ __('site.home.cta_start') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
            <div class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($types as $type)
                    @include('site.partials.type-card', ['type' => $type])
                @endforeach
            </div>
            <div class="mt-6 flex justify-center">
                <a href="{{ route('site.types') }}" class="btn-secondary h-11 justify-center px-5">{{ __('site.types.see_all') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-16">
        @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_steps'), 'title' => __('site.home.steps_title'), 'center' => true])
        <ol class="mt-10 grid gap-5 sm:grid-cols-3">
            @foreach (__('site.home.steps') as $i => $step)
                <li class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                    <span class="grid h-11 w-11 place-items-center rounded-xl bg-emerald-600 text-lg font-bold text-white">{{ Display::number($i + 1) }}</span>
                    <h3 class="mt-4 font-semibold text-gray-900">{{ $step['title'] }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ $step['text'] }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="bg-gray-50">
        <div class="mx-auto max-w-6xl px-4 py-16">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                @include('site.partials.section-head', ['eyebrow' => __('site.home.eyebrow_features'), 'title' => __('site.home.features_title')])
                <a href="{{ route('site.features') }}" class="inline-flex items-center gap-1 text-sm font-medium text-emerald-700 hover:underline">{{ __('site.nav.features') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
            <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (array_slice(__('site.features.items'), 0, 4) as $item)
                    @include('site.partials.feature-card', ['item' => $item])
                @endforeach
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 pt-16">
        <div class="rounded-3xl bg-gradient-to-br from-emerald-600 to-teal-700 px-6 py-10 text-white sm:px-12 lg:flex lg:items-center lg:justify-between lg:gap-10">
            <div class="max-w-2xl">
                <h2 class="text-2xl sm:text-3xl font-bold tracking-tight">{{ __('site.home.pricing_title') }}</h2>
                <p class="mt-2 text-emerald-50">{{ __('site.home.pricing_text') }}</p>
            </div>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row lg:mt-0 lg:shrink-0">
                <a href="{{ route('site.pricing') }}" class="inline-flex h-12 items-center justify-center whitespace-nowrap rounded-lg bg-white px-6 font-semibold text-emerald-800 shadow-sm hover:bg-emerald-50">{{ __('site.home.cta_pricing') }}</a>
                <a href="{{ route('register') }}" class="inline-flex h-12 items-center justify-center whitespace-nowrap gap-2 rounded-lg border border-white/60 px-6 font-medium text-white hover:bg-white/10">{{ __('site.home.cta_start') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-16">
        <div class="flex flex-col gap-6 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:flex-row sm:items-center sm:p-8">
            @include('site.partials.icon-tile', ['emoji' => '📱', 'size' => 'h-14 w-14'])
            <div class="sm:flex-1">
                <h2 class="text-xl font-bold text-gray-900">{{ __('site.home.app_title') }}</h2>
                <p class="mt-1 text-gray-600">{{ __('site.home.app_text') }}</p>
            </div>
            <a href="{{ config('hisabdali.site.app_url') }}" class="btn-primary h-12 justify-center px-6 text-base sm:shrink-0">@include('site.partials.icon', ['name' => 'download', 'class' => 'h-5 w-5']) {{ __('site.home.app_button') }}</a>
        </div>
    </section>
</x-layouts.site>
