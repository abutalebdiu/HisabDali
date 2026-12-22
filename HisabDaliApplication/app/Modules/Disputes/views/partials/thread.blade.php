{{--
    M20.02 What everybody wrote and did in a dispute, oldest first. Needs $messages (with photos), $dispute, $viewer (buyer, seller or
    support) and $photoRoute. HisabDali's own notes show to HisabDali only. Added by hand (batch 16).
--}}
@php
    use App\Modules\Disputes\Models\DisputeMessage; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $shown = $viewer === 'support' ? $messages : $messages->where('action', '!=', DisputeMessage::NOTE);
@endphp
<ol class="space-y-3 text-sm">
    @foreach ($shown as $message)
        @php $note = $message->action === DisputeMessage::NOTE; $own = $message->side === $viewer && ! $note; @endphp
        <li @class(['rounded-xl px-4 py-3', 'bg-amber-50' => $note, 'bg-emerald-50' => $own, 'bg-gray-50' => ! $own && ! $note])>
            <p class="flex flex-wrap justify-between gap-2">
                <span>@if ($message->side !== 'system')<span class="font-medium text-gray-900">{{ $own && $viewer !== 'support' ? __('dispute.you') : __('dispute.sides.'.$message->side) }}@if ($viewer === 'support' && $message->side === 'support' && $message->writer) ({{ $message->writer->name }})@endif</span>@endif <span class="text-gray-600">{{ __('dispute.actions.'.$message->action) }}</span></span>
                <span class="text-xs text-gray-500">{{ $time($message->created_at) }}</span>
            </p>
            @if (filled($message->body))<p class="mt-1 whitespace-pre-line break-words text-gray-900">{{ $message->body }}</p>@endif
            @if ($message->photos->isNotEmpty())
                <p class="mt-2 flex flex-wrap gap-2">
                    @foreach ($message->photos as $photo)
                        <a href="{{ route($photoRoute, [$dispute->number, $photo->id]) }}" target="_blank" rel="noopener"><img src="{{ route($photoRoute, [$dispute->number, $photo->id]) }}" alt="{{ __('dispute.photo_alt', ['n' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-24 w-24 rounded-lg border border-gray-200 object-cover"></a>
                    @endforeach
                </p>
            @endif
        </li>
    @endforeach
</ol>
