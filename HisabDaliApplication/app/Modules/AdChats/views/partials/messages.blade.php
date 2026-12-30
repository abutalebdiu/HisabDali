{{--
    M80.06 Messages of a talk, oldest first; also the answer of "anything new?" (…/fresh). What people wrote is plain text: a link in it
    cannot be pressed. Needs $chat, $messages (with photos), $viewer (buyer, poster or support), $photoRoute. Added by hand (batch 20).
--}}
@php
    use App\Modules\AdChats\Models\AdChatMessage; use App\Support\Display;
    // M80.18 (batch 48): a safe deal of the two makes such a warning harder; looked up once for the whole talk.
    $hard = fn ($m) => $m->side !== $viewer && array_intersect($m->warnings, ['advance', 'code', 'link']) !== [];
    $beside = $messages->contains($hard) && App\Modules\SafeDeals\Models\SafeDeal::query()->running()->where('ad_chat_id', $chat->getKey())->exists();
@endphp
@foreach ($messages as $message)
    @php $mine = $message->side === $viewer; $step = $message->what !== AdChatMessage::TEXT; @endphp
    <li data-no="{{ $message->message_no }}" @class(['flex', 'justify-end' => $mine])>
        <div @class(['max-w-[85%] rounded-2xl px-4 py-2.5 text-sm', 'bg-violet-50 ring-1 ring-violet-200' => $step, 'bg-emerald-50' => $mine && ! $step, 'bg-gray-100' => ! $mine && ! $step])>
            <p class="text-xs text-gray-500"><span class="font-medium text-gray-700">{{ $mine ? __('ad_chat.you') : $chat->nameOf($message->side) }}</span> · {{ Display::digits($message->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}@if ($message->auto) · <span class="font-medium text-violet-700">{{ __('ad_writer.auto.mark') }}</span>@endif</p>
            @if (filled($words = $message->words()))<p @class(['mt-0.5 whitespace-pre-line break-words text-gray-900', 'font-medium' => $step])>{{ $words }}</p>@endif
            @if ($message->photos->isNotEmpty())
                <p class="mt-2 flex flex-wrap gap-2">
                    @foreach ($message->photos as $photo)
                        <a href="{{ route($photoRoute, [$chat, $photo]) }}" target="_blank" rel="noopener"><img src="{{ route($photoRoute, [$chat, $photo]) }}" alt="{{ __('ad_chat.photo_alt', ['n' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-24 w-24 rounded-lg border border-gray-200 object-cover"></a>
                    @endforeach
                </p>
            @endif
            @foreach ($message->warnings as $warning)
                <p class="mt-2 rounded-lg bg-amber-100 px-2 py-1 text-xs font-medium text-amber-900" role="note">{{ __('ad_chat.warn.'.($mine ? 'sent' : 'got').'.'.$warning) }}</p>
            @endforeach
            @includeWhen($beside && $hard($message), 'safe_deals::partials.chat_warning')
        </div>
    </li>
@endforeach
