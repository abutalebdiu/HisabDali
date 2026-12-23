{{-- M20.04 One talk for the buyer. Needs $chat, $messages, $older, $latest, $why, $report. Added by hand (batch 17). --}}
<x-layouts.shop :title="$chat->business?->name">
    <div class="mx-auto max-w-3xl space-y-5">
        <a href="{{ route('account.chats.index') }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ __('shop_chat.mine') }}</a>
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h1 class="text-xl font-bold text-gray-900">{{ $chat->business?->name }} @if ($chat->business && App\Modules\IdentityChecks\Support\Identity::businessVerified($chat->business))@include('identity_checks::partials.mark')@endif</h1>
            <p class="mb-5 mt-1 break-words text-sm text-gray-600">{{ __('shop_chat.kinds.'.$chat->kind) }}@if ($chat->kind === 'listing' && $chat->listing?->isOnSale()): <a href="{{ route('shop.show', $chat->listing->slug) }}" class="font-medium text-emerald-700 hover:underline">{{ $chat->subject }}</a>@elseif ($chat->kind === 'order' && $chat->order?->shopOrder): <a href="{{ route('shop.order', $chat->order->shopOrder->number) }}#{{ $chat->order->number }}" class="font-mono font-medium text-emerald-700 hover:underline">{{ $chat->subject }}</a>@elseif ($chat->kind !== 'shop'): {{ $chat->subject }}@endif</p>
            @include('shop_chats::partials.thread', ['viewer' => 'buyer', 'photoRoute' => 'account.chats.photo', 'showRoute' => 'account.chats.show', 'freshRoute' => 'account.chats.fresh'])
            @include('shop_chats::partials.form', ['action' => route('account.chats.write', $chat)])
        </section>
        <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            @include('shop_chats::partials.tools', ['side' => 'buyer', 'routes' => ['block' => 'account.chats.block', 'report' => 'account.chats.report']])
        </section>
    </div>
</x-layouts.shop>
