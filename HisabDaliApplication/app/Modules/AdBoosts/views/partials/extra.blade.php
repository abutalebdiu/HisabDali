{{-- M80.10 On the look page of a draft (and among my ads) when the free places are used up: one more can be bought, while the admin sells it. Needs $ad. Added by hand (batch 20). --}}
@php $offer = App\Modules\AdBoosts\Support\AdPrices::price('extra', $ad, 0); @endphp
@if ($offer !== null && App\Modules\AdBoosts\Support\AdBoosts::whyNot($ad, 'extra') === null)
    <p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{{ __('ad_boosts.extra_line', ['amount' => App\Modules\Ledger\Support\Money::show($offer)]) }} <a href="{{ route('account.ads.boost', $ad) }}" class="font-semibold underline">{{ __('ad_boosts.extra_link') }}</a></p>
@endif
