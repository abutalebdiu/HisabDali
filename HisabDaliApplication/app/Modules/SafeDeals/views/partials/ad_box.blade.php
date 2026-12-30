{{-- M80.18 On the page of an ad, for the one who may buy it: a safe deal. Nothing at all while they are shut or this ad takes none. Needs $ad. Added by hand (batch 48). --}}
@php use App\Modules\AdChats\Support\AdOffers; use App\Modules\SafeDeals\Support\SafeDealAds; $safe = SafeDealAds::box(auth('web')->user(), $ad); @endphp
@if ($safe !== null)
    <div id="safe_deal" class="mt-4 rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm">
        <h3 class="font-semibold text-indigo-950">{{ __('safe_deals.title') }}</h3>
        <p class="mt-1 text-gray-700">{{ __('safe_deals.short') }}</p>
        @if ($safe['deal'])<a href="{{ route('account.safe_deals.show', $safe['deal']->number) }}" class="btn-secondary mt-3 h-11 w-full justify-center">{{ __('safe_deals.box.open') }}</a>
        @elseif ($safe['reserved'])<p class="mt-2 font-medium text-indigo-950">{{ __('safe_deals.box.reserved') }}</p>
        @else<a href="{{ route('account.safe_deals.create', $ad->getKey()) }}" rel="nofollow" class="btn-secondary mt-3 h-11 w-full justify-center">{{ __('safe_deals.box.ask', ['price' => AdOffers::taka($safe['price'])]) }}</a>@endif
    </div>
@endif
