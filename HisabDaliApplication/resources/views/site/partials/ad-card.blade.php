@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\SampleAds as A; @endphp
{{-- One sample ad (SampleAds), marked as one; real ads have classifieds::partials.card (batch 20). Picture, TOP and urgent marks, title, price, place and age, who posted it. Marked "personal ad" so it is never mixed up with a shop product. --}}
<a href="{{ route('ads.show', $ad['slug']) }}" class="group flex flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm transition hover:shadow-md">
    <span @class(['relative grid h-32 place-items-center text-5xl sm:h-36', 'bg-gradient-to-br from-violet-50 to-fuchsia-50' => ! $ad['top'], 'bg-gradient-to-br from-amber-50 to-yellow-100' => $ad['top']]) aria-hidden="true">
        {{ $ad['icon'] }}
        @if ($ad['top'])<span class="absolute left-2 top-2 rounded-full bg-amber-500 px-2 py-0.5 text-xs font-semibold text-white">{{ __('market.ads.top') }}</span>@endif
        @if ($ad['urgent'])<span class="absolute right-2 top-2 rounded-full bg-red-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('market.ads.urgent') }}</span>@endif
        <span class="absolute bottom-2 left-2 rounded-full bg-gray-700 px-2 py-0.5 text-xs font-semibold text-white">{{ __('ads_public.sample') }}</span>
        <span class="absolute bottom-2 right-2 rounded-full bg-black/60 px-2 py-0.5 text-xs text-white">📷 {{ Display::number($ad['photos']) }}</span>
    </span>
    <span class="flex flex-1 flex-col p-3 sm:p-4">
        <span class="font-medium leading-snug text-gray-900 group-hover:text-emerald-700">{{ C::t($ad['title']) }}</span>
        <span class="mt-1"><span class="font-semibold text-emerald-700">{{ A::priceLabel($ad) }}</span>@if ($ad['negotiable']) <span class="rounded bg-amber-50 px-1.5 py-0.5 text-xs font-medium text-amber-700">{{ __('site.shop.negotiable') }}</span>@endif</span>
        <span class="mt-1 flex items-center gap-1 text-xs text-gray-500">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-3.5 w-3.5'])<span class="min-w-0 flex-1 truncate">{{ C::t($ad['area']) }}, {{ C::t($ad['district_name']) }} · {{ A::age($ad['days']) }}</span></span>
        <span class="mt-auto pt-2"><span @class(['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium', 'bg-violet-50 text-violet-700' => $ad['poster_kind'] === 'person', 'bg-sky-50 text-sky-700' => $ad['poster_kind'] === 'business'])>{{ __('market.ads.kind_'.$ad['poster_kind']) }}</span></span>
    </span>
</a>
