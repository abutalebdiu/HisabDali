{{-- PG-P12 One business type: what it is for, its menus, a day's work, the modules it gets (Plan/06 §2–3). --}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; @endphp

<x-layouts.site :title="C::t($type)">
    <section class="border-b border-gray-100 bg-gradient-to-b from-emerald-50 to-white">
        <div class="mx-auto max-w-6xl px-4 py-10 sm:py-14">
            <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
                <a class="hover:text-emerald-700" href="{{ route('home') }}">{{ __('site.nav.home') }}</a>
                <span aria-hidden="true">/</span>
                <a class="hover:text-emerald-700" href="{{ route('site.types') }}">{{ __('site.types.title') }}</a>
                <span aria-hidden="true">/</span>
                <span class="text-gray-700" aria-current="page">{{ C::t($type) }}</span>
            </nav>
            <div class="mt-5 grid gap-8 lg:grid-cols-2 lg:items-center">
                <div>
                    <div class="flex items-center gap-4">
                        <span class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl bg-white text-4xl shadow-md ring-1 ring-emerald-100" aria-hidden="true">{{ $type['icon'] }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-emerald-700">{{ $group['icon'] }} {{ C::t($group) }}</p>
                            <h1 class="mt-1 text-3xl font-bold tracking-tight text-gray-900 sm:text-4xl">{{ C::t($type) }}</h1>
                        </div>
                    </div>
                    <p class="mt-5 text-lg leading-relaxed text-gray-600">{{ C::t($type['intro']) }}</p>
                    <div class="mt-6 grid gap-3 sm:flex">
                        @if ($type['status'] === 'open')
                        <a href="{{ route('register', ['type' => $type['code']]) }}" class="btn-primary h-12 justify-center px-6 text-base">{{ __('site.home.cta_start') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
                        @else
                        <p class="flex h-12 items-center justify-center rounded-lg bg-amber-50 px-6 font-medium text-amber-800 ring-1 ring-inset ring-amber-200">{{ __('business_types.coming_soon') }}</p>
                        @endif
                        <a href="{{ route('site.pricing') }}" class="btn-secondary h-12 justify-center px-6 text-base">{{ __('site.home.cta_pricing') }}</a>
                    </div>
                </div>

                {{-- Sample panel: the sidebar this type gets. --}}
                <div class="overflow-hidden rounded-3xl border border-gray-200 bg-white shadow-xl">
                    <div class="flex items-center justify-between border-b border-gray-100 bg-gray-50 px-5 py-3">
                        <p class="text-sm font-semibold text-gray-700">{{ __('site.type.sample_title') }}</p>
                        <span class="shrink-0 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">{{ __('site.type.sample_badge') }}</span>
                    </div>
                    <div class="grid grid-cols-5">
                        <ul class="col-span-2 space-y-1 border-r border-gray-100 bg-emerald-900 p-3 text-xs text-emerald-50">
                            <li class="rounded-lg bg-white/15 px-2 py-1.5 font-medium">{{ __('site.type.sample_dashboard') }}</li>
                            @foreach (array_slice($type['menus'], 0, 6) as $menu)
                                <li class="truncate rounded-lg px-2 py-1.5">{{ C::t($menu) }}</li>
                            @endforeach
                            <li class="rounded-lg px-2 py-1.5">{{ __('site.type.sample_reports') }}</li>
                        </ul>
                        <div class="col-span-3 space-y-3 p-4">
                            <div class="grid grid-cols-2 gap-2">
                                <div class="rounded-xl bg-emerald-50 p-3"><p class="text-xs text-gray-500">{{ __('site.type.sample_income') }}</p><p class="mt-1 font-bold text-emerald-700">৳{{ Display::number(number_format(12450)) }}</p></div>
                                <div class="rounded-xl bg-amber-50 p-3"><p class="text-xs text-gray-500">{{ __('site.type.sample_dues') }}</p><p class="mt-1 font-bold text-amber-700">৳{{ Display::number(number_format(3200)) }}</p></div>
                            </div>
                            <div class="rounded-xl border border-gray-100 p-3">
                                <p class="text-xs font-medium text-gray-700">{{ C::t($type['menus'][0] ?? $type) }}</p>
                                <div class="mt-2 space-y-1.5">
                                    <div class="h-2 w-full rounded-full bg-gray-100"></div>
                                    <div class="h-2 w-4/5 rounded-full bg-gray-100"></div>
                                    <div class="h-2 w-3/5 rounded-full bg-gray-100"></div>
                                </div>
                            </div>
                            <div class="flex h-16 items-end gap-1.5 rounded-xl border border-gray-100 p-3">
                                @foreach ([40, 65, 50, 80, 60, 90, 75] as $h)
                                    <span class="flex-1 rounded-t-md bg-emerald-400" style="height: {{ $h }}%"></span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-14">
        @include('site.partials.section-head', ['eyebrow' => $type['own'] ? __('site.type.own_module').' · '.$type['own'] : null, 'title' => __('site.type.menus_title'), 'text' => __('site.type.menus_text')])
        <ul class="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($type['menus'] as $menu)
                <li class="flex items-center gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-emerald-600 text-white">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4'])</span>
                    <span class="min-w-0 flex-1 font-medium text-gray-800">{{ C::t($menu) }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="bg-gray-50">
        <div class="mx-auto max-w-6xl px-4 py-14">
            @include('site.partials.section-head', ['title' => __('site.type.steps_title'), 'center' => true])
            <ol class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($type['steps'] as $i => $step)
                    <li class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                        <span class="grid h-11 w-11 place-items-center rounded-xl bg-emerald-600 text-lg font-bold text-white">{{ Display::number($i + 1) }}</span>
                        <p class="mt-4 leading-relaxed text-gray-700">{{ C::t($step) }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-14">
        <div class="grid gap-5 lg:grid-cols-3">
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('site.type.core_title') }}</h2>
                <ul class="mt-4 space-y-3 text-sm text-gray-700">
                    @foreach (\App\Support\Site\BusinessGuide::core() as $c)
                        <li class="flex items-center gap-3"><span class="text-xl" aria-hidden="true">{{ $c[0] }}</span><span class="min-w-0 flex-1">{{ C::t(['bn' => $c[1], 'en' => $c[2]]) }}</span></li>
                    @endforeach
                </ul>
            </div>
            <div class="rounded-2xl border-2 border-emerald-600 bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('site.type.signup_title') }}</h2>
                <ul class="mt-4 space-y-3 text-sm text-gray-700">
                    @forelse ($type['signup'] as $m)
                        <li class="flex items-center gap-3"><span class="text-emerald-600">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-5 w-5'])</span><span class="min-w-0 flex-1">{{ C::t($m) }}</span></li>
                    @empty
                        <li class="text-gray-500">—</li>
                    @endforelse
                </ul>
            </div>
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('site.type.optional_title') }}</h2>
                <ul class="mt-4 space-y-3 text-sm text-gray-700">
                    @forelse ($type['optional'] as $m)
                        <li class="flex items-center gap-3"><span class="text-gray-400">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-5 w-5'])</span><span class="min-w-0 flex-1">{{ C::t($m) }}</span></li>
                    @empty
                        <li class="text-gray-500">—</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </section>

    @if ($others !== [])
        <section class="mx-auto max-w-6xl px-4 pb-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h2 class="text-xl font-bold text-gray-900">{{ __('site.type.others') }}</h2>
                <a href="{{ route('site.types') }}" class="flex shrink-0 items-center gap-1 whitespace-nowrap text-sm font-medium text-emerald-700 hover:underline">{{ __('site.type.back') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                @foreach ($others as $other)
                    @include('site.partials.type-card', ['type' => $other])
                @endforeach
            </div>
        </section>
    @endif

    @include('site.partials.cta', $type['status'] === 'open' ? ['title' => __('site.type.cta_title'), 'text' => __('site.type.cta_text')] : [])
</x-layouts.site>
