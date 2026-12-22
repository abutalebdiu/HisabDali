{{--
    M20.04 The messages with a button for older ones. The page asks for new ones every few seconds; without JavaScript "look for new
    messages" does it. Needs $chat, $messages, $older, $latest, $viewer, $photoRoute, $showRoute and $freshRoute (or null). Added by hand (batch 17).
--}}
@if ($older)<p class="mb-3 text-center"><a href="{{ route($showRoute, [$chat, 'before' => $messages->first()->message_no]) }}" class="btn-link">{{ __('shop_chat.older') }}</a></p>@endif
<ol id="chat_list" class="space-y-3" aria-live="polite">
    @include('shop_chats::partials.messages')
</ol>
<span id="last"></span>
@if (! $latest)
    <p class="mt-3 text-center"><a href="{{ route($showRoute, $chat) }}" class="btn-link">{{ __('shop_chat.to_latest') }}</a></p>
@elseif ($freshRoute !== null)
    <noscript><p class="mt-3 text-center"><a href="{{ route($showRoute, $chat) }}#last" class="btn-link">{{ __('shop_chat.look') }}</a></p></noscript>
    <script>
        {{-- Only what is new comes, as a piece of the page; what is being typed stays. --}}
        (() => {
            const list = document.getElementById('chat_list'), url = @js(route($freshRoute, $chat));
            const look = async () => {
                if (document.hidden) return;
                const last = list.querySelector('li:last-child');
                try {
                    const answer = await fetch(url + '?after=' + (last ? last.dataset.no : 0), {headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'});
                    if (!answer.ok || answer.redirected) return;
                    const html = (await answer.text()).trim();
                    if (html === '') return;
                    list.insertAdjacentHTML('beforeend', html);
                    document.getElementById('last').scrollIntoView({block: 'nearest', behavior: 'smooth'});
                } catch (e) { /* no line now: the next look asks again */ }
            };
            setInterval(look, {{ max(3, (int) App\Modules\ShopChats\Support\ChatSettings::get('poll_seconds')) * 1000 }});
        })();
    </script>
@endif
