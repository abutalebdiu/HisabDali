{{-- M20.04 On a complaint's or dispute's page at HisabDali: read what the two wrote about the order. Needs $order (SellerOrder or null). Added by hand (batch 17). --}}
@allowed('admin.shop_chat.view')
@php $orderChat = $order ? App\Modules\ShopChats\Support\ChatReading::ofOrder($order) : null; @endphp
@if ($orderChat)
    <section class="card text-sm">
        <a href="{{ route('admin.shop_chats.show', $orderChat) }}" class="font-medium text-indigo-700 hover:underline">{{ __('shop_chat.admin.of_order', ['count' => App\Support\Display::number($orderChat->last_no)]) }}</a>
        <p class="help">{{ __('shop_chat.admin.written') }}</p>
    </section>
@endif
@endallowed
