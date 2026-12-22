{{--
    M20.04 A button to write to the seller about a product, one's own order or the shop. Give one of: $listing (OnlineListing), $order
    (SellerOrder of the buyer), $store (SellerStore). Nothing shows while the chat is off, for the shop's own people, or for an order
    made without an account. Signed out it leads through the log-in page. Safe with an includeIf anywhere. Added by hand (batch 17).
--}}
@php
    $chatAbout = match (true) {
        ($listing ?? null) !== null => ['listing' => $listing->slug],
        ($order ?? null) !== null => $order->buyer_user_id !== null && (string) $order->buyer_user_id === (string) auth('web')->id() && ($order->payment_method === 'cod' || $order->paid_at !== null) ? ['order' => $order->number] : null,
        ($store ?? null) !== null => ['shop' => $store->slug],
        default => null,
    };
    $chatShop = ($listing ?? $order ?? $store ?? null)?->business;
    $chatShown = $chatAbout !== null && App\Modules\ShopChats\Support\ChatSettings::enabled() && $chatShop !== null
        && ! (auth('web')->user() !== null && App\Modules\ShopChats\Support\ShopChats::isOwn($chatShop, auth('web')->user()));
@endphp
@if ($chatShown)
    <a href="{{ route('account.chats.create', $chatAbout) }}" rel="nofollow" class="btn-secondary mt-3 h-11 justify-center px-4">@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-5 w-5']) {{ __('shop_chat.start') }}</a>
@endif
