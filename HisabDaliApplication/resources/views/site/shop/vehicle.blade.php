{{--
    PG-P18 Vehicle listing (M15.14, sample content): truck, pickup, car, rickshaw or auto-rickshaw sold by any business.
    No bag and no delivery: the buyer calls, sends a message or books a viewing. Registration shows its first part only;
    the ownership transfer (BRTA) is the buyer's and seller's own job. Buttons send nothing yet.
--}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; $v = $product['vehicle']; $reg = C::maskedRegistration($product); @endphp

<x-layouts.shop :title="C::t($product['name'])" :current="$product['category']">
    <p class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">{{ __('site.shop.sample_page') }}</p>
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-emerald-700" href="{{ route('shop.index') }}">{{ __('site.shop.title') }}</a>
        <span aria-hidden="true">/</span>
        <a class="hover:text-emerald-700" href="{{ route('shop.products', ['category' => $category['slug']]) }}">{{ C::t($category) }}</a>
        <span aria-hidden="true">/</span>
        <span class="text-gray-700">{{ C::t($product['name']) }}</span>
    </nav>

    <div class="mt-4 grid gap-6 lg:grid-cols-2">
        <div>
            <div class="relative grid h-72 place-items-center rounded-3xl border border-gray-200 bg-gradient-to-br from-amber-50 to-orange-50 text-8xl shadow-sm lg:h-96" aria-hidden="true">
                {{ $product['icon'] }}
                <span class="absolute left-4 top-4 rounded-full bg-gray-900 px-3 py-1 text-sm font-semibold text-white">{{ C::t($v['condition']) }}</span>
            </div>
            <div class="mt-3 grid grid-cols-4 gap-3" aria-hidden="true">
                @foreach (['from-amber-50 to-orange-50 ring-2 ring-amber-500', 'from-orange-50 to-white', 'from-amber-50 to-white', 'from-gray-50 to-white'] as $bg)
                    <span class="grid h-16 place-items-center rounded-xl border border-gray-200 bg-gradient-to-br {{ $bg }} text-3xl">{{ $product['icon'] }}</span>
                @endforeach
            </div>
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-3 py-1 text-sm font-medium text-amber-700">{{ $category['icon'] }} {{ C::t($category) }}</span>
            <h1 class="mt-3 text-2xl font-bold text-gray-900 sm:text-3xl">{{ C::t($product['name']) }}</h1>
            <p class="mt-1 text-sm text-gray-500">{{ Display::digits($v['year']) }} · {{ $v['km'] ? __('site.shop.km', ['km' => Display::number(number_format($v['km']))]) : C::t($v['condition']) }} · {{ C::t($v['fuel']) }}</p>
            <p class="mt-3 flex flex-wrap items-baseline gap-2"><span class="text-3xl font-bold text-emerald-700">৳{{ Display::number(C::lakhs($product['price'])) }}</span>
                <span @class(['rounded-full px-2.5 py-0.5 text-xs font-medium', 'bg-amber-50 text-amber-700' => $product['negotiable'], 'bg-gray-100 text-gray-700' => ! $product['negotiable']])>{{ $product['negotiable'] ? __('site.shop.negotiable') : __('site.shop.fixed_price') }}</span></p>
            <p class="mt-3 flex items-center rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">@include('site.partials.icon', ['name' => 'pin', 'class' => 'mr-2 h-4 w-4 shrink-0']) {{ __('site.shop.pickup_only') }} ({{ C::t($product['area']) }})</p>

            <div class="mt-6 space-y-3">
                <a href="{{ route('shop.contact', $product['slug']) }}#call" class="btn-primary h-12 w-full justify-center text-base">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-5 w-5']) {{ __('site.shop.call_seller') }}</a>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><a href="{{ route('shop.contact', $product['slug']) }}#viewing" class="btn-secondary h-12 w-full justify-center text-base">@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-5 w-5']) {{ __('site.shop.message_seller') }}</a></div>
                    <div><a href="{{ route('shop.contact', $product['slug']) }}#viewing" class="btn-secondary h-12 w-full justify-center text-base">@include('site.partials.icon', ['name' => 'calendar', 'class' => 'h-5 w-5']) {{ __('site.shop.book_viewing') }}</a></div>
                </div>
            </div>

            @include('site.partials.wishlist-button', ['slug' => $product['slug']])

            <div class="mt-6 rounded-xl bg-gray-50 p-4">
                <p class="text-sm font-semibold text-gray-900">{{ __('site.shop.vehicle_tips_title') }}</p>
                <ul class="mt-3 space-y-2 text-sm text-gray-700">
                    @foreach (__('site.shop.vehicle_tips') as $tip)
                        <li class="flex gap-3"><span class="shrink-0 text-emerald-700">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5'])</span><span class="min-w-0 flex-1">{{ $tip }}</span></li>
                    @endforeach
                </ul>
            </div>

            <a href="{{ route('shop.seller', $seller['slug']) }}" class="mt-4 flex items-center gap-3 rounded-xl border border-gray-200 p-4 hover:border-emerald-400">
                @include('site.partials.icon-tile', ['emoji' => $seller['icon'], 'size' => 'h-10 w-10'])
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-gray-500">{{ __('site.shop.seller') }}</p>
                    <p class="font-semibold text-gray-900">{{ C::t($seller['name']) }} <span class="ml-1 rounded-full bg-gray-700 px-2 py-0.5 text-xs font-medium text-white">{{ __('ads_public.sample') }}</span></p>
                    <p class="text-xs text-gray-500">{{ C::t($seller['area']) }}</p>
                </div>
                <span class="shrink-0 text-emerald-700">@include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</span>
            </a>
        </div>
    </div>

    <section class="mt-8 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
        <h2 class="font-semibold text-gray-900">{{ __('site.shop.details') }}</h2>
        <p class="mt-2 leading-relaxed text-gray-700">{{ C::t($product['description']) }}</p>
        <h2 class="mt-6 font-semibold text-gray-900">{{ __('site.shop.vehicle_specs') }}</h2>
        <dl class="mt-2 grid text-sm sm:grid-cols-2">
            @foreach ([
                __('site.shop.spec_year') => Display::digits($v['year']),
                __('site.shop.spec_km') => $v['km'] ? __('site.shop.km', ['km' => Display::number(number_format($v['km']))]) : '—',
                __('site.shop.spec_fuel') => C::t($v['fuel']),
                __('site.shop.spec_condition') => C::t($v['condition']),
                __('site.shop.spec_registration') => $reg ?? __('site.shop.not_registered'),
                __('site.shop.spec_area') => C::t($product['area']),
            ] as $label => $value)
                <div class="flex justify-between gap-4 border-b border-gray-100 py-2 sm:mr-6"><dt class="text-gray-500">{{ $label }}</dt><dd class="text-right font-medium text-gray-900">{{ $value }}</dd></div>
            @endforeach
        </dl>
        @if ($reg)<p class="mt-2 text-xs text-gray-500">{{ __('site.shop.registration_hint') }}</p>@endif
    </section>

    @if ($related !== [])
        <section class="mt-10">
            <h2 class="text-xl font-bold text-gray-900">{{ __('site.shop.related') }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ($related as $item)
                    @include('site.partials.product-card', ['product' => $item])
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.shop>
