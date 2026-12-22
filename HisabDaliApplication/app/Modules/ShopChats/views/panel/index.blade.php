{{-- M20.04 Messages of buyers (/panel/shop_chats). Needs $chats, $tab, $counts, $search. Added by hand (batch 17). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('shop_chat.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('shop_chat.title') }}</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('shop_chat.panel.intro') }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'panel.shop_chats.index', 'statuses' => __('shop_chat.panel.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])

    <form method="GET" action="{{ route('panel.shop_chats.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('shop_chat.panel.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('panel.shop_chats.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($chats->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('shop_chat.panel.empty') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($chats as $chat)
                <li class="card flex flex-wrap items-center gap-2 text-sm">
                    <span class="min-w-0 flex-1"><a href="{{ route('panel.shop_chats.show', $chat) }}#last" @class(['btn-link !px-0', '!font-semibold' => $chat->seller_unread > 0])>{{ $chat->buyer?->name }}</a>
                        <span class="block break-words text-gray-600">{{ __('shop_chat.kinds.'.$chat->kind) }}@if ($chat->kind !== 'shop'): {{ $chat->subject }}@endif · {{ Display::digits($chat->last_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</span></span>
                    @if ($chat->seller_unread > 0)<span class="rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('shop_chat.new_count', ['count' => Display::number($chat->seller_unread)]) }}</span>@endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $chats->links() }}</div>
    @endif
</x-layouts.panel>
