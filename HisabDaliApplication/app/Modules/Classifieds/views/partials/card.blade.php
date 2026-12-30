{{-- M80.04 One real ad in a list: picture, marks, title, price, facts, place, age, whose it is. Needs $ad with AdCatalog::WITH loaded. Never a number. Added by hand (batch 20). --}}
@php use App\Modules\Classifieds\Support\AdCatalog; use App\Support\Display; $top = $ad->onTop(); $light = $ad->has('highlight'); $line = AdCatalog::line($ad); @endphp
<a href="{{ route('ads.show', $ad->slug) }}" @class(['group flex min-w-0 flex-col overflow-hidden rounded-2xl border bg-white shadow-sm transition hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-500', 'border-gray-200' => ! $light, 'border-amber-400 bg-amber-50 ring-1 ring-amber-300' => $light])>
    <span class="relative grid h-32 place-items-center bg-violet-50 text-5xl sm:h-36">
        @if ($photo = AdCatalog::photo($ad))<img src="{{ $photo }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover">@else<span aria-hidden="true">{{ $ad->category?->icon ?: $ad->category?->parent?->icon ?: '🏷️' }}</span>@endif
        @if ($top)<span class="absolute left-2 top-2 rounded-full bg-amber-500 px-2 py-0.5 text-xs font-semibold text-white">{{ __('market.ads.top') }}</span>@endif
        @if ($ad->has('urgent'))<span class="absolute right-2 top-2 rounded-full bg-red-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('market.ads.urgent') }}</span>@endif
        @if ($ad->photos->count() > 1)<span class="absolute bottom-2 right-2 rounded-full bg-black/60 px-2 py-0.5 text-xs text-white">{{ __('market.ads.photos', ['count' => Display::number($ad->photos->count())]) }}</span>@endif
    </span>
    <span class="flex min-w-0 flex-1 flex-col p-3 sm:p-4">
        <span class="break-words font-medium leading-snug text-gray-900 group-hover:text-violet-700">{{ $ad->title }}</span>
        <span class="mt-1"><span class="font-semibold text-emerald-700">{{ $ad->priceLabel() }}</span>@if ($ad->negotiable) <span class="rounded bg-amber-50 px-1.5 py-0.5 text-xs font-medium text-amber-700">{{ __('site.shop.negotiable') }}</span>@endif</span>
        @if ($line !== '')<span class="mt-1 block truncate text-xs text-gray-600">{{ $line }}</span>@endif
        <span class="mt-1 flex items-center gap-1 text-xs text-gray-500">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-3.5 w-3.5 shrink-0'])<span class="min-w-0 flex-1 truncate">{{ $ad->placeLabel() }} · {{ AdCatalog::age($ad) }}</span></span>
        <span class="mt-auto flex flex-wrap gap-1 pt-2">
            <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-violet-50 text-violet-700' => $ad->business_id === null, 'bg-sky-50 text-sky-700' => $ad->business_id !== null])>{{ __('market.ads.kind_'.($ad->business_id === null ? 'person' : 'business')) }}</span>
            @if ($ad->isVerified())@include('identity_checks::partials.mark')@endif
            @include('safe_deals::partials.reserved')
            @include('ad_ratings::partials.card')
            @if ($ad->condition)<span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ $ad->conditionLabel() }}</span>@endif
        </span>
    </span>
</a>
