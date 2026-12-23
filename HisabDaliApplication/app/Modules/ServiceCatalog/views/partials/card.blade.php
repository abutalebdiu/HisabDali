{{-- M81.01 One bookable service: picture, name, the lowest price of the providers, time and warranty. Needs $item (ServiceItem with category), $from (service id => paisa, Offers::from) and $here (bool: those prices are of the buyer's district). Added by hand (batch 22). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ServiceCatalog\Support\Catalog; use App\Support\Display; $least = $from[(string) $item->getKey()] ?? null; $days = Catalog::warranty($item); @endphp
<a href="{{ route('services.show', $item->slug) }}" class="group flex min-w-0 flex-col rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition hover:border-teal-300 hover:shadow-md">
    <span class="grid h-12 w-12 place-items-center rounded-xl bg-teal-50 text-2xl" aria-hidden="true">{{ $item->icon ?? $item->category->icon }}</span>
    <span class="mt-3 break-words font-semibold text-gray-900 group-hover:text-teal-700">{{ $item->label() }}</span>
    <span @class(['mt-1 text-sm', 'font-semibold text-teal-700' => $least !== null, 'text-gray-500' => $least === null])>
        @if ($least === null){{ __('services_public.card.'.($here ? 'nobody_here' : 'nobody')) }}
        @elseif ($item->isQuoted()){{ $least === 0 ? __('services_public.card.visit_free') : __('services_public.card.visit_from', ['amount' => Money::show($least)]) }}
        @elseif ($item->price_type === 'hourly'){{ __('services_public.card.hour_from', ['amount' => Money::show($least)]) }}
        @else{{ __('market.ads.price_from', ['amount' => Money::show($least)]) }}@endif
    </span>
    <span class="mt-auto flex flex-wrap gap-x-3 gap-y-1 pt-2 text-xs text-gray-500">
        <span class="inline-flex items-center gap-1">@include('site.partials.icon', ['name' => 'clock', 'class' => 'h-3.5 w-3.5']) {{ __('market.services.minutes', ['count' => Display::number($item->minutes)]) }}</span>
        @if ($days > 0)<span class="inline-flex items-center gap-1">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-3.5 w-3.5']) {{ __('market.services.warranty_days', ['days' => Display::number($days)]) }}</span>@endif
    </span>
</a>
