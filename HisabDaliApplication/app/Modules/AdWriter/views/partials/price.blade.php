{{-- M80.17 The middle of what others ask goes into the price with one press; too few of them propose nothing. Inside the form of the draft; needs $ad with its category. Added by hand (batch 48). --}}
@php use App\Modules\Classifieds\Support\AdMarket; use App\Modules\Classifieds\Support\AdSettings; $range = AdMarket::range($ad); @endphp
@if ($range)
    <p class="mt-2"><button type="submit" name="do" value="ai_price" class="btn-secondary">{{ __('ad_writer.price.take', ['price' => AdMarket::taka($range['middle'])]) }}</button> <span class="text-xs text-gray-600">{{ __('ad_writer.price.note') }}</span></p>
@elseif (AdSettings::get('market_on'))
    <p class="mt-2 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ __('ad_writer.price.none') }}</p>
@endif
