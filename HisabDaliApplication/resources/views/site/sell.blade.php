{{--
    PG-P19 Sell on HisabDali (Seller Center intro, M15.11–M15.14, M19.08): steps, what can be sold
    (vehicles included), sale areas with the admin's charge tiers, seller rules.
--}}
@php use App\Support\Display; use App\Modules\Settings\ShopRules; use App\Support\Site\Locations; @endphp
<x-layouts.site :title="__('site.sell.title')">
    @include('site.partials.page-head', ['heading' => __('site.sell.title'), 'intro' => __('site.sell.intro')])

    <section class="mx-auto max-w-6xl px-4 py-14">
        @include('site.partials.section-head', ['title' => __('site.sell.steps_title')])
        <ol class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (__('site.sell.steps') as $i => $step)
                <li class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                    <span class="grid h-9 w-9 place-items-center rounded-full bg-emerald-600 font-bold text-white">{{ Display::number($i + 1) }}</span>
                    <h3 class="mt-4 font-semibold text-gray-900">{{ $step['title'] }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ $step['text'] }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="bg-gray-50">
        <div class="mx-auto max-w-6xl px-4 py-14">
            @include('site.partials.section-head', ['title' => __('site.sell.what_title'), 'text' => __('site.sell.what_text')])
            <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (__('site.sell.what') as $item)
                    <div class="flex gap-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                        @include('site.partials.icon-tile', ['emoji' => $item['icon']])
                        <div class="min-w-0 flex-1">
                            <h3 class="font-semibold text-gray-900">{{ $item['title'] }}</h3>
                            <p class="mt-1 text-sm text-gray-600">{{ $item['text'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-14 grid gap-6 lg:grid-cols-2">
        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
            <h2 class="flex items-center text-xl font-bold text-gray-900">@include('site.partials.icon', ['name' => 'truck', 'class' => 'mr-2 h-6 w-6 text-emerald-700']){{ __('site.sell.area_title') }}</h2>
            <p class="mt-2 text-gray-600">{{ __('site.sell.area_text') }}</p>
            <ul @class(['mt-5 grid gap-3 text-center', 'grid-cols-3' => count(ShopRules::charges()) === 3, 'grid-cols-4' => count(ShopRules::charges()) === 4])>
                @foreach (ShopRules::charges() as $key => $amount)
                    <li class="rounded-xl border border-emerald-200 bg-emerald-50 px-2 py-4">
                        <span class="block text-sm text-emerald-800">{{ __('site.shop.tiers.'.$key) }}</span>
                        <span class="mt-1 block text-2xl font-bold text-gray-900">৳{{ Display::number($amount) }}</span>
                    </li>
                @endforeach
            </ul>
            <ul class="mt-5 space-y-2 text-sm text-gray-700">
                @foreach (__('site.sell.area_rules') as $rule)
                    <li class="flex gap-3"><span class="shrink-0 text-emerald-700">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-5 w-5'])</span><span class="min-w-0 flex-1">{{ $rule }}</span></li>
                @endforeach
                <li class="flex gap-3"><span class="shrink-0 text-emerald-700">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-5 w-5'])</span><span class="min-w-0 flex-1">{{ ShopRules::vehicleFee() === null ? __('site.sell.vehicle_fee_free') : __('site.sell.vehicle_fee', ['amount' => Display::number(number_format(ShopRules::vehicleFee())), 'days' => Display::number(ShopRules::get('vehicle_days'))]) }}</span></li>
            </ul>
        </div>
        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
            <h2 class="flex items-center text-xl font-bold text-gray-900">@include('site.partials.icon', ['name' => 'shield', 'class' => 'mr-2 h-6 w-6 text-emerald-700']){{ __('site.sell.rules_title') }}</h2>
            <ul class="mt-5 space-y-3 text-sm text-gray-700">
                @foreach (__('site.sell.rules') as $rule)
                    <li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-md bg-emerald-600 text-white">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-3.5 w-3.5'])</span><span class="min-w-0 flex-1">{{ $rule }}</span></li>
                @endforeach
            </ul>
            <p class="mt-6 text-sm text-gray-600"><a class="font-medium text-emerald-700 hover:underline" href="{{ route('site.pricing') }}">{{ __('site.sell.fee_text') }}</a></p>
            <div class="mt-6 grid gap-3 sm:grid-cols-2">
                <a href="{{ route('register') }}" class="btn-primary h-12 justify-center text-base">{{ __('site.sell.start') }}</a>
                <a href="{{ route('shop.index') }}" class="btn-secondary h-12 justify-center text-base">{{ __('site.sell.see_shop') }}</a>
            </div>
        </div>
    </section>
</x-layouts.site>
