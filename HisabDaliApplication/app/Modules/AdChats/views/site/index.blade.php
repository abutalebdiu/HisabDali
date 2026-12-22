{{-- M80.06 "বিজ্ঞাপনের মেসেজ" (/account/messages). Needs $chats, $tab, $counts, $user, $calls, $blocks. Added by hand (batch 20). --}}
@php use App\Modules\AdChats\Models\AdChat; use App\Modules\Classifieds\Models\Ad; use App\Support\Display; @endphp
<x-layouts.site :title="__('ad_chat.title')">
    @include('site.partials.page-head', ['heading' => __('ad_chat.title'), 'intro' => __('ad_chat.intro'), 'parent' => [__('account.menu'), route('account.home')]])
    <section class="mx-auto max-w-4xl space-y-5 px-4 py-8">
        @if (session('status'))<p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>@endif
        <nav class="flex flex-wrap gap-2 text-sm" aria-label="{{ __('ad_chat.tabs_label') }}">
            @foreach ($counts as $key => $count)
                <a href="{{ route('account.ad_chats.index', $key === 'all' ? [] : ['about' => $key]) }}" @class(['rounded-full px-3 py-1.5', 'bg-violet-600 font-medium text-white' => $tab === $key, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $tab !== $key]) @if ($tab === $key) aria-current="page" @endif>{{ __('ad_chat.tabs.'.$key) }} ({{ Display::number($count) }})</a>
            @endforeach
            <a href="{{ route('account.ad_calls.index') }}" @class(['rounded-full px-3 py-1.5', 'bg-amber-100 font-medium text-amber-900' => $calls > 0, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $calls === 0])>{{ __('ad_chat.call.link', ['count' => Display::number($calls)]) }}</a>
        </nav>

        @if ($chats->isEmpty())
            <div class="rounded-2xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm"><p>{{ __('ad_chat.empty') }}</p><a href="{{ route('ads.index') }}" class="btn-secondary mt-3">{{ __('ad_chat.browse') }}</a></div>
        @else
            <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white px-5 shadow-sm">
                @foreach ($chats as $chat)
                    @php $side = $chat->sideOf($user); $new = $chat->unreadOf($side); @endphp
                    <li class="flex flex-wrap items-center gap-2 py-4 text-sm">
                        <span class="min-w-0 flex-1"><a href="{{ route('account.ad_chats.show', $chat) }}#last" @class(['break-words text-violet-800 hover:underline', 'font-semibold' => $new > 0, 'font-medium' => $new === 0])>{{ $chat->subject }}</a>
                            <span class="block break-words text-gray-600">{{ $chat->nameOf(AdChat::other($side)) }} · {{ __('ad_chat.tabs.'.$side) }} · {{ Display::digits($chat->last_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}@if ($chat->ad?->state === Ad::SOLD) · {{ __('ad_chat.ad_sold') }}@endif</span></span>
                        @if ($new > 0)<span class="rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('ad_chat.new_count', ['count' => Display::number($new)]) }}</span>@endif
                    </li>
                @endforeach
            </ul>
            {{ $chats->links() }}
        @endif

        @if ($blocks->isNotEmpty())
            <details class="rounded-2xl border border-gray-200 bg-white p-5 text-sm shadow-sm">
                <summary class="cursor-pointer font-medium text-gray-700">{{ __('ad_chat.block.list') }} ({{ Display::number($blocks->count()) }})</summary>
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($blocks as $block)
                        <li class="flex items-center justify-between gap-3 py-2"><span class="min-w-0 break-words">{{ $block->person?->name }}</span><form method="POST" action="{{ route('account.ad_chats.unblock', $block) }}">@csrf<button type="submit" class="btn-secondary">{{ __('ad_chat.block.off') }}</button></form></li>
                    @endforeach
                </ul>
            </details>
        @endif
        <p class="flex flex-wrap gap-x-5 gap-y-2 text-sm"><a href="{{ route('account.chats.index') }}" class="font-medium text-emerald-700 hover:underline">{{ __('ad_chat.shops') }}</a><a href="{{ route('account.messages.edit') }}" class="font-medium text-emerald-700 hover:underline">{{ __('ad_chat.order_news') }}</a></p>
    </section>
</x-layouts.site>
