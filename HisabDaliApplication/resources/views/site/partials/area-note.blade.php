{{--
    Above a list of products (M16.06): how many are left out because they do not reach the buyer, with "সব দেখান", or
    that all are shown and the grey ones do not. Needs $filters (ShopFilters), $hidden, $route and $extra (what else
    stands in the address). While a union is chosen it also says what the whole upazila has, and $found is how many this
    list has (batch 50). Added by hand (batch 13).
--}}
@php use App\Modules\Storefront\Support\BuyerArea; use App\Support\Display; @endphp
@if ($filters->district === null)
    <p class="mt-4 flex items-center rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">@include('site.partials.icon', ['name' => 'pin', 'class' => 'mr-2 h-5 w-5 shrink-0']){{ __('site.shop.location_hint') }}</p>
@elseif ($hidden > 0)
    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm shadow-sm">
        <span class="flex min-w-0 flex-1 items-center text-gray-700">@include('site.partials.icon', ['name' => 'truck', 'class' => 'mr-2 h-5 w-5 shrink-0 text-emerald-700']){{ __($filters->all ? 'storefront.area.greyed' : 'storefront.area.hidden', ['count' => Display::number($hidden), 'place' => BuyerArea::label()]) }}</span>
        <a href="{{ route($route, $extra + $filters->query(['all' => $filters->all ? null : 1])) }}" class="whitespace-nowrap font-medium text-emerald-700 hover:underline">{{ __($filters->all ? 'storefront.area.only_mine' : 'storefront.area.show_all') }}</a>
    </div>
@endif
@if (isset($found) && $filters->union !== null)
    @php $words = $filters->unionWords(); $more = $filters->moreInUpazila($found); @endphp
    <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
        <span>{{ __($found === 0 ? 'storefront.union.nothing' : 'storefront.union.only', ['union' => $words['union'], 'count' => Display::number($found)]) }}</span>
        @if ($more > 0)<a href="{{ route($route, $extra + $filters->query(['union' => null])) }}" class="font-medium underline">{{ __('storefront.union.whole', ['upazila' => $words['upazila'], 'count' => Display::number($found + $more)]) }}</a>@endif
    </p>
@endif
