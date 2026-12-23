{{--
    M20.01 What everybody wrote and did in a complaint, oldest first. Needs $messages (with photos), $complaint, $viewer (buyer, seller
    or support) and $photoRoute (route name of a picture). HisabDali's own notes show to HisabDali only. Added by hand (batch 15).
--}}
@php
    use App\Modules\Complaints\Models\ComplaintMessage; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $shown = $viewer === 'support' ? $messages : $messages->where('action', '!=', ComplaintMessage::NOTE);
@endphp
<ol class="space-y-3 text-sm">
    @foreach ($shown as $message)
        <li @class(['rounded-xl px-4 py-3', 'bg-amber-50' => $message->action === ComplaintMessage::NOTE, 'bg-emerald-50' => $message->side === $viewer && $message->action !== ComplaintMessage::NOTE, 'bg-gray-50' => $message->side !== $viewer])>
            <p class="flex flex-wrap justify-between gap-2">
                <span><span class="font-medium text-gray-900">{{ $message->side === 'system' ? '' : ($message->side === $viewer && $viewer !== 'support' ? __('complaint.you') : $complaint->says('sides.'.$message->side)) }}@if ($viewer === 'support' && $message->side === 'support' && $message->writer) ({{ $message->writer->name }})@endif</span> <span class="text-gray-600">{{ $complaint->says('actions.'.$message->action) }}</span></span>
                <span class="text-xs text-gray-500">{{ $time($message->created_at) }}</span>
            </p>
            @if (filled($message->body))<p class="mt-1 whitespace-pre-line break-words text-gray-900">{{ $message->body }}</p>@endif
            @if ($message->photos->isNotEmpty())
                <p class="mt-2 flex flex-wrap gap-2">
                    @foreach ($message->photos as $photo)
                        <a href="{{ route($photoRoute, [$complaint->number, $photo->id]) }}" target="_blank" rel="noopener"><img src="{{ route($photoRoute, [$complaint->number, $photo->id]) }}" alt="{{ __('complaint.photo_alt', ['n' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-24 w-24 rounded-lg border border-gray-200 object-cover"></a>
                    @endforeach
                </p>
            @endif
        </li>
    @endforeach
</ol>
