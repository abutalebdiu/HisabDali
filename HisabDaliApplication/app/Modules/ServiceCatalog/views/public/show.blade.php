{{--
    PG-P31 একটা সেবা / One service (M81.01, M81.05): what is in it and what is not, time, warranty, how its price is made, and the
    providers who do it where the buyer is, each with their own price. The buyer sorts and picks; HisabDali never picks (owner,
    13 December 2026). Where it is shut or nobody works yet stands the short form. Added by hand (batch 22).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceProviders\Support\Offers; use App\Modules\Storefront\Support\BuyerArea; use App\Support\Display; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog; use App\Support\Site\Upazilas;
    $place = $district === null ? null : implode(', ', array_filter([$upazila === null ? null : Upazilas::label($district, $upazila), SampleCatalog::t(Locations::district($district))]));
    $about = $item->lines('about'); $in = $item->lines('includes'); $out = $item->lines('excludes');
    $url = route('services.show', $item->slug);
@endphp
<x-layouts.market :title="$item->label()" active="services">
    @push('head')
        <link rel="canonical" href="{{ $url }}">
        <meta name="description" content="{{ \Illuminate\Support\Str::limit($item->label().'. '.implode(', ', $in), 155) }}">
    @endpush
    <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.index') }}" class="hover:text-teal-700">{{ __('market.tabs.services') }}</a> › <a href="{{ route('services.category', $item->category->slug) }}" class="hover:text-teal-700">{{ $item->category->label() }}</a></nav>

    <div class="mt-3 grid gap-6 lg:grid-cols-3">
        <section class="min-w-0 lg:col-span-1">
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="flex items-center gap-3">
                    <span class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-teal-50 text-3xl" aria-hidden="true">{{ $item->icon ?? $item->category->icon }}</span>
                    <h1 class="min-w-0 break-words text-xl font-bold text-gray-900 sm:text-2xl">{{ $item->label() }}</h1>
                </div>
                @include('service_ratings::partials.service')
                @foreach ($about as $line)<p class="mt-3 text-sm text-gray-700">{{ $line }}</p>@endforeach
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-xl bg-gray-50 p-3"><dt class="text-xs text-gray-500">{{ __('market.services.time') }}</dt><dd class="font-semibold text-gray-900">{{ __('market.services.minutes', ['count' => Display::number($item->minutes)]) }}</dd></div>
                    <div class="rounded-xl bg-gray-50 p-3"><dt class="text-xs text-gray-500">{{ __('market.services.warranty') }}</dt><dd class="font-semibold text-gray-900">{{ $warranty > 0 ? __('market.services.warranty_days', ['days' => Display::number($warranty)]) : __('market.services.no_warranty') }}</dd></div>
                </dl>
                @if ($item->options->isNotEmpty())
                    <h2 class="mt-4 text-sm font-semibold text-gray-900">{{ __('services_public.options') }}</h2>
                    <ul class="mt-1 text-sm text-gray-700">@foreach ($item->options as $o)<li>• {{ $o->label() }}</li>@endforeach</ul>
                @endif
                @if ($in !== [])
                    <h2 class="mt-4 text-sm font-semibold text-gray-900">{{ __('market.services.includes') }}</h2>
                    <ul class="mt-1 space-y-1 text-sm text-gray-700">@foreach ($in as $line)<li class="flex gap-2"><span class="text-emerald-600" aria-hidden="true">✔</span> {{ $line }}</li>@endforeach</ul>
                @endif
                @if ($out !== [])
                    <h2 class="mt-4 text-sm font-semibold text-gray-900">{{ __('market.services.excludes') }}</h2>
                    <ul class="mt-1 space-y-1 text-sm text-gray-700">@foreach ($out as $line)<li class="flex gap-2"><span class="text-red-500" aria-hidden="true">✕</span> {{ $line }}</li>@endforeach</ul>
                @endif
                <h2 class="mt-4 text-sm font-semibold text-gray-900">{{ __('services_public.price_how') }}</h2>
                <p class="mt-1 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('services_public.price_types.'.$item->price_type) }}</p>
                <p class="mt-3 text-sm"><a href="{{ route('services.policy') }}" class="font-medium text-teal-700 hover:underline">{{ __('services_public.policy.title') }} →</a></p>
            </div>
        </section>

        <section class="min-w-0 lg:col-span-2" id="providers">
            <form method="GET" action="{{ $url }}" class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                <input type="hidden" name="keep" value="1">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="district" class="label">{{ __('market.services.your_district') }}</label>
                        @include('site.partials.location-select', ['id' => 'district', 'selected' => $district, 'placeholder' => __('market.post.choose'), 'class' => 'input h-11'])
                    </div>
                    <div>
                        <label for="upazila" class="label">{{ __('location.upazila') }}</label>
                        @include('site.partials.upazila-select', ['id' => 'upazila', 'districtId' => 'district', 'selected' => $upazila, 'class' => 'input h-11'])
                    </div>
                    @if ($item->options->isNotEmpty())
                        <div>
                            <label for="option" class="label">{{ __('services_public.option') }}</label>
                            <select id="option" name="option" class="input h-11">
                                <option value="">{{ __('services_public.any_option') }}</option>
                                @foreach ($item->options as $o)<option value="{{ $o->id }}" @selected($option?->is($o))>{{ $o->label() }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    <div>
                        <label for="sort" class="label">{{ __('market.filters.sort') }}</label>
                        <select id="sort" name="sort" class="input h-11">
                            @foreach (Offers::SORTS as $s)<option value="{{ $s }}" @selected($sort === $s)>{{ __('services_public.sorts.'.$s) }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <button type="submit" class="mt-3 inline-flex h-11 items-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700">{{ __('services_public.show') }}</button>
            </form>
            @if ($upazila !== null && BuyerArea::upazila() === $upazila)@include('service_catalog::partials.union_note', ['where' => 'page'])@endif

            @if ($district === null)
                <div class="mt-5 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">
                    <p>{{ __('services_public.pick_place') }}</p>
                    @if ($everywhere !== null && ! $item->isQuoted())<p class="mt-2 font-semibold text-teal-700">{{ __('services_public.everywhere_from', ['amount' => Money::show($everywhere)]) }}</p>@endif
                </div>
            @elseif ($cards->isEmpty())
                <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-900">
                    <h2 class="font-semibold">{{ __('services_public.not_here.title', ['place' => $place]) }}</h2>
                    <p class="mt-1 text-sm">{{ __($open ? 'services_public.not_here.nobody' : 'services_public.not_here.shut') }}</p>
                </div>
                @include('site_messages::site.ask')
            @else
                @unless ($booking)<p class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('services_public.shut_now') }}</p>@endunless
                <h2 class="mt-5 font-semibold text-gray-900">{{ __('services_public.found', ['count' => Display::number($cards->count()), 'place' => $place]) }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('services_public.you_pick') }}</p>
                <ul class="mt-3 space-y-3">
                    @foreach ($cards as $card)<li>@include('service_providers::partials.card', ['card' => $card, 'button' => $booking ? null : false])</li>@endforeach
                </ul>
            @endif
        </section>
    </div>

    @include('service_plans::partials.offers')

    @if ($others->isNotEmpty())
        <section class="mt-10">
            <h2 class="text-lg font-bold text-gray-900">{{ __('services_public.others') }}</h2>
            <div class="mt-3 flex flex-wrap gap-2">@foreach ($others as $o)<a href="{{ route('services.show', $o->slug) }}" class="rounded-full border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-700 hover:border-teal-300">{{ $o->icon ?? $item->category->icon }} {{ $o->label() }}</a>@endforeach</div>
        </section>
    @endif
</x-layouts.market>
