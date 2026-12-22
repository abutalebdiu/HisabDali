{{-- M21.02 The usual price crossed out, how much less it is and until when; nothing without an offer. Needs $product (ShopCatalog). Added by hand (batch 18). --}}
@if ($product['offer'] ?? null)
    <span class="whitespace-nowrap text-xs text-gray-400 line-through">{{ App\Support\Site\ShopCatalog::taka($product['before_paisa']) }}</span>@if ($long ?? false) <span class="block text-sm font-medium text-red-700">{{ $product['offer']['name'] }} · {{ __('shop_offer.until', ['date' => App\Support\Display::date($product['offer']['until'])]) }}</span>@endif
@endif
