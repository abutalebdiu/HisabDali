{{-- PG-P01 Home: hero, all services, all business types, three steps, features, pricing teaser, app; which of them and in what order is the admin's (M24.06, $content from HomeContent::site()). --}}
@php use App\Support\Display; use App\Support\Site\SiteContent; @endphp

<x-layouts.site :title="__('site.home.title')" :description="$content['title'] ?? __('site.tagline')">
    @include('home_content::partials.notice', ['page' => 'site'])
    <section class="border-b border-gray-100 bg-gradient-to-b from-emerald-50 to-white">
        <div class="mx-auto max-w-6xl px-4 py-12 sm:py-20 flex flex-col gap-12 lg:flex-row lg:items-center">
            <div class="lg:flex-1">
                <span class="inline-flex w-fit items-center gap-2 rounded-full bg-white px-3 py-1 text-sm font-medium text-emerald-700 shadow-sm ring-1 ring-emerald-200">@include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-4 w-4']) {{ __('site.home.badge') }}</span>
                <h1 class="mt-5 text-balance text-4xl sm:text-5xl font-bold leading-tight tracking-tight text-gray-900">{{ $content['title'] ?? __('site.home.hero_title') }}</h1>
                <p class="mt-5 text-lg leading-relaxed text-gray-600">{{ $content['text'] ?? __('site.home.hero_text') }}</p>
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

    @foreach ($content['sections'] as $section)
        @include('site.home-parts.'.$section, ['faqs' => $content['faqs']])
    @endforeach
</x-layouts.site>
