{{-- PG-P03 Pricing: tiers, discounts, add-ons, SMS packs, questions (Plan v4 fee rules; admin can change all of them). --}}
@php use App\Support\Display; @endphp

<x-layouts.site :title="__('site.pricing.title')">
    @include('site.partials.page-head', ['heading' => __('site.pricing.title'), 'intro' => __('site.pricing.intro')])

    <section class="mx-auto max-w-6xl px-4 py-14">
        {{-- The admin switches the fees on (M32.09); until then nobody pays anything. --}}
        @unless (\App\Modules\Billing\Support\FeeSettings::enabled())<p class="mb-8 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900 ring-1 ring-emerald-200">{{ __('site.pricing.off_note') }}</p>@endunless
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (__('site.pricing.tiers') as $i => $tier)
                <div @class(['relative flex flex-col rounded-2xl bg-white p-6', 'border-2 border-emerald-600 shadow-lg' => $i === 2, 'border border-gray-200 shadow-sm' => $i !== 2])>
                    @if ($i === 2)
                        <span class="absolute -top-3 left-6 inline-flex items-center gap-1 rounded-full bg-emerald-600 px-3 py-0.5 text-xs font-medium text-white">@include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-3.5 w-3.5']) {{ __('site.pricing.popular') }}</span>
                    @endif
                    <h2 class="text-lg font-semibold text-gray-900">{{ $tier['name'] }}</h2>
                    <p class="mt-3"><span class="text-4xl font-bold tracking-tight text-gray-900">৳{{ Display::number($tier['price']) }}</span><span class="text-gray-500">{{ __('site.pricing.per_month') }}</span></p>
                    <p class="mt-2 flex items-center gap-1.5 text-sm font-medium text-emerald-700">@include('site.partials.icon', ['name' => 'user', 'class' => 'h-4 w-4']) {{ __('site.pricing.users', ['count' => Display::number($tier['users'])]) }}</p>
                    <p class="mt-4 flex-1 text-sm leading-relaxed text-gray-600">{{ $tier['for'] }}</p>
                    <a href="{{ route('register') }}" @class(['mt-6 h-11 justify-center', 'btn-primary' => $i === 2, 'btn-secondary' => $i !== 2])>{{ __('site.pricing.choose') }}</a>
                </div>
            @endforeach
        </div>
        <p class="mt-6 flex items-start gap-2 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200"><span class="mt-0.5">@include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-4 w-4'])</span><span class="min-w-0 flex-1">{{ __('site.pricing.discount') }}</span></p>
    </section>

    <section class="bg-gray-50">
        <div class="mx-auto max-w-6xl px-4 py-14 grid gap-6 lg:grid-cols-2">
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold text-gray-900">{{ __('site.pricing.addons_title') }}</h2>
                @if (\App\Modules\Billing\Support\Meters::enabled()->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('site.pricing.addons_off') }}</p>@endif
                <ul class="mt-4 divide-y divide-gray-100 text-sm">
                    @foreach (__('site.pricing.addons') as $addon)
                        <li class="flex items-center justify-between gap-4 py-3"><span class="text-gray-700">{{ $addon['name'] }}</span><span class="shrink-0 font-semibold text-gray-900">৳{{ Display::number($addon['price']) }}<span class="font-normal text-gray-500">{{ __('site.pricing.per_month') }}</span></span></li>
                    @endforeach
                </ul>
            </div>
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold text-gray-900">{{ __('site.pricing.sms_title') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('site.pricing.sms_text') }}</p>
                <div class="mt-4 overflow-hidden rounded-xl border border-gray-200">
                    <table class="table">
                        <thead><tr>@foreach (__('site.pricing.sms_head') as $head)<th scope="col">{{ $head }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach (__('site.pricing.sms') as $pack)
                                <tr>
                                    <td>{{ Display::number($pack['count']) }} {{ __('site.pricing.sms_unit') }}</td>
                                    <td class="font-semibold">৳{{ Display::number($pack['price']) }}</td>
                                    <td>৳{{ Display::number($pack['each']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-3xl px-4 pt-14">
        @include('site.partials.section-head', ['title' => __('site.pricing.faq_title'), 'center' => true])
        <div class="mt-8">@include('site.partials.faq', ['items' => __('site.pricing.faq')])</div>
    </section>

    @include('site.partials.cta')
</x-layouts.site>
