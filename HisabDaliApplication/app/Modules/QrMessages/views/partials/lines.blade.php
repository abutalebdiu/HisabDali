{{-- M35.04 What both sides wrote, for the business and for HisabDali; never who the sender is. Needs $message, $lines, $photoRoute. Added by hand (batch 23). --}}
@php use App\Support\Display; @endphp
<ol class="space-y-3">
    @foreach ($lines as $line)
        @php $mine = $line->side === 'owner'; @endphp
        <li @class(['flex', 'justify-end' => $mine])>
            <div @class(['max-w-[85%] rounded-2xl px-4 py-2.5 text-sm', 'bg-emerald-50' => $mine, 'bg-gray-100' => ! $mine])>
                <p class="text-xs text-gray-500"><span class="font-medium text-gray-700">{{ $mine ? ($line->relationLoaded('writer') && $line->writer ? $line->writer->name : __('qr_messages.sides.owner')) : __('qr_messages.sides.sender') }}</span> · {{ Display::digits($line->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</p>
                @if (filled($line->body))<p class="mt-0.5 whitespace-pre-line break-words text-gray-900">{{ $line->body }}</p>@elseif ($loop->first)<p class="mt-0.5 text-gray-900">{{ $message->topicLabel() }}</p>@endif
                @if ($line->photo_path)<p class="mt-2"><a href="{{ route($photoRoute, [$message->id, $line->id]) }}" target="_blank" rel="noopener"><img src="{{ route($photoRoute, [$message->id, $line->id]) }}" alt="{{ __('qr_messages.panel.photo_alt') }}" loading="lazy" class="max-h-56 rounded-lg border border-gray-200"></a></p>@endif
                @if (! $mine)@foreach ((array) $line->warnings as $warning)<p class="mt-1 text-xs text-amber-800">{{ __('qr_messages.warn.'.$warning) }}</p>@endforeach @endif
            </div>
        </li>
    @endforeach
</ol>
