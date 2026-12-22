{{-- M20.04 Messages of a talk, oldest first; also the answer of "anything new?" (…/fresh). Needs $chat, $messages (with photos and writer), $viewer (buyer, seller or support), $photoRoute. Added by hand (batch 17). --}}
@php use App\Support\Display; @endphp
@foreach ($messages as $message)
    @php $mine = $message->side === $viewer; @endphp
    <li data-no="{{ $message->message_no }}" @class(['flex', 'justify-end' => $mine])>
        <div @class(['max-w-[85%] rounded-2xl px-4 py-2.5 text-sm', 'bg-emerald-50' => $mine, 'bg-gray-100' => ! $mine])>
            <p class="text-xs text-gray-500"><span class="font-medium text-gray-700">{{ match (true) { $mine && $viewer === 'buyer' => __('shop_chat.you'), $message->side === 'seller' => $viewer === 'buyer' ? $chat->business?->name : ($message->writer?->name ?? $chat->business?->name), default => $chat->buyer?->name } }}</span> · {{ Display::digits($message->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</p>
            @if (filled($message->body))<p class="mt-0.5 whitespace-pre-line break-words text-gray-900">{{ $message->body }}</p>@endif
            @if ($message->photos->isNotEmpty())
                <p class="mt-2 flex flex-wrap gap-2">
                    @foreach ($message->photos as $photo)
                        <a href="{{ route($photoRoute, [$chat, $photo]) }}" target="_blank" rel="noopener"><img src="{{ route($photoRoute, [$chat, $photo]) }}" alt="{{ __('shop_chat.photo_alt', ['n' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-24 w-24 rounded-lg border border-gray-200 object-cover"></a>
                    @endforeach
                </p>
            @endif
            @if ($message->contact)<p class="mt-1 text-xs text-amber-800">{{ __('shop_chat.contact.'.(str_contains((string) $message->body, App\Modules\ShopChats\Support\ChatText::HIDDEN) ? 'hidden' : ($mine ? 'sent' : 'got'))) }}</p>@endif
        </div>
    </li>
@endforeach
