{{-- M20.04 One talk for the seller. Needs $chat, $messages, $older, $latest, $why, $report. Added by hand (batch 17). --}}
<x-layouts.panel :title="$chat->buyer?->name">
    <a href="{{ route('panel.shop_chats.index') }}" class="btn-link !px-0">← {{ __('shop_chat.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold sm:text-2xl">{{ $chat->buyer?->name }}</h1>
    <p class="mb-4 break-words text-sm text-gray-600">{{ __('shop_chat.kinds.'.$chat->kind) }}@if ($chat->kind === 'listing' && $chat->listing && App\Support\Access\Access::allows('commerce.seller.listing.view')): <a href="{{ route('panel.online_listings.show', $chat->listing) }}" class="underline">{{ $chat->subject }}</a>@elseif ($chat->kind === 'order' && $chat->order && App\Support\Access\Access::allows('commerce.seller.order.view')): <a href="{{ route('panel.seller_orders.show', $chat->order) }}" class="font-mono underline">{{ $chat->subject }}</a>@elseif ($chat->kind !== 'shop'): {{ $chat->subject }}@endif</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            @include('shop_chats::partials.thread', ['viewer' => 'seller', 'photoRoute' => 'panel.shop_chats.photo', 'showRoute' => 'panel.shop_chats.show', 'freshRoute' => 'panel.shop_chats.fresh'])
            @allowed('commerce.seller.chat.reply')
            @include('shop_chats::partials.form', ['action' => route('panel.shop_chats.write', $chat)])
            @endallowed
        </section>
        <aside>
            @allowed('commerce.seller.chat.reply')
            <section class="card">@include('shop_chats::partials.tools', ['side' => 'seller', 'routes' => ['block' => 'panel.shop_chats.block', 'report' => 'panel.shop_chats.report']])</section>
            @endallowed
        </aside>
    </div>
</x-layouts.panel>
