{{-- M20.04 "আমার মেসেজ" (/account/chats). Needs $chats. Added by hand (batch 17). --}}
@php use App\Support\Display; @endphp
<x-layouts.site :title="__('shop_chat.mine')">
    @include('site.partials.page-head', ['heading' => __('shop_chat.mine'), 'intro' => __('shop_chat.buyer.intro'), 'parent' => [__('account.menu'), route('account.home')]])
    <section class="mx-auto max-w-4xl space-y-6 px-4 py-8">
        @if ($chats->isEmpty())
            <p class="rounded-2xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm">{{ __('shop_chat.buyer.empty') }}</p>
        @else
            <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white px-5 shadow-sm">
                @foreach ($chats as $chat)
                    <li class="flex flex-wrap items-center gap-2 py-4 text-sm">
                        <span class="min-w-0 flex-1"><a href="{{ route('account.chats.show', $chat) }}#last" @class(['text-emerald-800 hover:underline', 'font-semibold' => $chat->buyer_unread > 0, 'font-medium' => $chat->buyer_unread === 0])>{{ $chat->business?->name }}</a>
                            <span class="block break-words text-gray-600">{{ __('shop_chat.kinds.'.$chat->kind) }}@if ($chat->kind !== 'shop'): {{ $chat->subject }}@endif · {{ Display::digits($chat->last_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</span></span>
                        @if ($chat->buyer_unread > 0)<span class="rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('shop_chat.new_count', ['count' => Display::number($chat->buyer_unread)]) }}</span>@endif
                    </li>
                @endforeach
            </ul>
            {{ $chats->links() }}
        @endif
    </section>
</x-layouts.site>
