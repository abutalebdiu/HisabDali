{{--
    M22.02 The header bell (FR-M22.02-09), added by hand: the unread count across every business of the
    signed-in person, the newest unread items with their business chip, "সব পড়া হয়েছে ধরুন" and a link to the
    inbox. Drop-in for the bell <details> block of resources/views/components/layouts/panel.blade.php:

        @includeIf('notifications::partials.bell')

    Shows nothing for a guest. Two small queries per page (count and the newest few).
--}}
@auth
    @php
        $bellUser = auth()->user();
        $bellCount = \App\Modules\Notifications\Support\Notify::unreadCount($bellUser);
        $bellItems = $bellCount > 0 ? \App\Modules\Notifications\Support\Notify::latestUnread($bellUser) : collect();
        $bellShown = \App\Support\Display::number($bellCount > 99 ? 99 : $bellCount).($bellCount > 99 ? '+' : '');
    @endphp
    <details class="relative">
        <summary class="list-none relative p-2 rounded-lg text-gray-600 hover:bg-gray-100 cursor-pointer" title="{{ __('notifications.title') }}">
            @include('site.partials.icon', ['name' => 'bell', 'class' => 'h-5 w-5'])
            @if ($bellCount > 0)
                <span class="absolute -top-0.5 -right-0.5 min-w-[1.1rem] rounded-full bg-red-600 px-1 text-center text-[10px] font-semibold leading-4 text-white">{{ $bellShown }}</span>
                <span class="sr-only">{{ __('notifications.inbox.unread_count', ['n' => $bellShown]) }}</span>
            @else
                <span class="sr-only">{{ __('notifications.title') }}</span>
            @endif
        </summary>
        <div class="absolute right-0 mt-2 w-80 max-w-[90vw] card !p-0 text-sm z-40">
            @if ($bellItems->isEmpty())
                <p class="p-4 text-gray-600">{{ __('notifications.msg.empty') }}</p>
            @else
                <ul class="max-h-96 overflow-y-auto divide-y divide-gray-100">
                    @foreach ($bellItems as $bellItem)
                        <li>
                            <a href="{{ $bellItem->safeUrl() ? route('panel.notifications.open', $bellItem->id) : route('panel.notifications.index') }}" class="block px-4 py-3 hover:bg-gray-50">
                                <span class="text-xs text-gray-500">{{ $bellItem->business?->name ?? __('notifications.inbox.platform') }}</span>
                                <span class="block font-medium text-gray-900">{{ $bellItem->title ?? __('notifications.options.group_key.'.$bellItem->group_key) }}</span>
                                <span class="block text-gray-600 line-clamp-2">{{ $bellItem->body }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            <div class="flex items-center justify-between gap-2 border-t border-gray-100 px-4 py-2">
                <a href="{{ route('panel.notifications.index') }}" class="btn-link">{{ __('notifications.inbox.see_all') }}</a>
                @if ($bellCount > 0)
                    <form method="POST" action="{{ route('panel.notifications.read_all') }}">
                        @csrf
                        <input type="hidden" name="before" value="{{ now()->toIso8601String() }}">
                        <button type="submit" class="btn-link">{{ __('notifications.msg.mark_all_read') }}</button>
                    </form>
                @endif
            </div>
        </div>
    </details>
@endauth
