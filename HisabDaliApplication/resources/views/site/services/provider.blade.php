{{--
    PG-P32 সেবাদাতার প্রোফাইল / Provider profile (M81.10, M81.12): who they are,
    where they work, rating, jobs, verified and police clearance, visit charge
    and their own price for every service they offer, then reviews.
--}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\SampleServices as S; @endphp

<x-layouts.market :title="C::t($provider['name'])" active="services">
    <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.index') }}" class="hover:text-teal-700">{{ __('market.tabs.services') }}</a> › <span class="text-gray-800">{{ __('market.services.provider') }}</span></nav>

    <section class="mt-3 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <span class="grid h-20 w-20 shrink-0 place-items-center rounded-full bg-teal-50 text-4xl" aria-hidden="true">{{ $provider['icon'] }}</span>
            <div class="min-w-0 flex-1">
                <h1 class="text-2xl font-bold text-gray-900">{{ C::t($provider['name']) }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ __('market.services.kind_'.$provider['kind']) }} · {{ C::t($provider['areas']) }}, {{ C::t($provider['district_name']) }} · {{ __('market.services.since', ['year' => Display::digits((string) $provider['since'])]) }}</p>
                <div class="mt-2">@include('site.partials.provider-badges', ['provider' => $provider])</div>
            </div>
        </div>
        <p class="mt-4 text-gray-700">{{ C::t($provider['about']) }}</p>
        <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
            <div class="rounded-xl bg-gray-50 p-3"><dt class="text-xs text-gray-500">{{ __('market.services.visit_charge') }}</dt><dd class="font-semibold text-gray-900">{{ $provider['visit_charge'] > 0 ? '৳'.Display::number(number_format($provider['visit_charge'])) : __('market.services.no_visit_charge') }}</dd></div>
            <div class="rounded-xl bg-gray-50 p-3"><dt class="text-xs text-gray-500">{{ __('market.services.next_free') }}</dt><dd class="font-semibold text-gray-900">{{ __('market.slots.'.$provider['next_slot']) }}</dd></div>
            <div class="rounded-xl bg-gray-50 p-3"><dt class="text-xs text-gray-500">{{ __('market.services.confirm_in') }}</dt><dd class="font-semibold text-gray-900">{{ __('market.services.minutes', ['count' => Display::number(S::CONFIRM_MINUTES)]) }}</dd></div>
        </dl>
    </section>

    <section class="mt-6">
        <h2 class="text-xl font-bold text-gray-900">{{ __('market.services.their_prices') }}</h2>
        <ul class="mt-3 space-y-3">
            @foreach ($services as $s)
                <li class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-teal-50 text-2xl" aria-hidden="true">{{ $s['icon'] }}</span>
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('services.show', $s['slug']) }}" class="font-semibold text-gray-900 hover:text-teal-700">{{ C::t($s['name']) }}</a>
                        <p class="mt-0.5 text-xs text-gray-600">
                            @foreach ($s['options'] as $o)
                                @isset($provider['prices'][$s['slug']][$o['key']])<span class="mr-2 whitespace-nowrap">{{ C::t($o) }}: <b>{{ S::priceLabel($s, $provider, $o['key']) }}</b></span>@endisset
                            @endforeach
                        </p>
                    </div>
                    <a href="{{ route('services.book', [$s['slug'], 'provider' => $provider['slug']]) }}" class="inline-flex h-10 items-center justify-center rounded-xl bg-teal-600 px-5 text-sm font-semibold text-white hover:bg-teal-700">{{ __('market.services.book') }}</a>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="mt-6 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-gray-900">{{ __('market.services.reviews_title') }}</h2>
        <ul class="mt-3 divide-y divide-gray-100 text-sm">
            @foreach (__('market.services.sample_reviews') as $r)
                <li class="py-3"><p><span class="font-semibold text-amber-600">{{ str_repeat('★', $r[1]) }}</span> <span class="font-medium text-gray-900">{{ $r[0] }}</span></p><p class="mt-1 text-gray-700">{{ $r[2] }}</p></li>
            @endforeach
        </ul>
        <p class="mt-2 text-xs text-gray-500">{{ __('market.services.reviews_note') }}</p>
    </section>
</x-layouts.market>
