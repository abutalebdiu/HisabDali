{{-- M20.04 The seller's first message to the buyer of an order. Needs $order. Added by hand (batch 17). --}}
<x-layouts.panel :title="__('shop_chat.panel.write_buyer')">
    <a href="{{ route('panel.seller_orders.show', $order) }}" class="btn-link !px-0">← <span class="font-mono">{{ $order->number }}</span></a>
    <h1 class="mt-2 mb-4 text-xl font-semibold sm:text-2xl">{{ $order->buyer_name }}</h1>
    <section class="card max-w-3xl">
        <p class="text-sm text-gray-600">{{ __('shop_chat.panel.first') }}</p>
        @allowed('commerce.seller.chat.reply')
        @include('shop_chats::partials.form', ['action' => route('panel.shop_chats.store', $order), 'why' => null])
        @endallowed
    </section>
</x-layouts.panel>
