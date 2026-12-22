{{-- M20.04 On the seller's order page: write to the buyer. Needs $order. Added by hand (batch 17). --}}
@allowed('commerce.seller.chat.view')
@if (App\Modules\ShopChats\Support\ShopChats::sellerMay($order))
    <a href="{{ route('panel.shop_chats.create', $order) }}" class="btn-secondary">{{ __('shop_chat.panel.write_buyer') }}</a>
@endif
@endallowed
