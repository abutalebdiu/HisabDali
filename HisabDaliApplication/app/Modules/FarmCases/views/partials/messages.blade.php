{{--
    M27.04 What both sides wrote. A medicine and its dose come only out of the checked entry as it is now; one that was withdrawn or is
    being checked again says so. Needs $case, $messages (entries, photos), $entries (by key), $viewer (farm or expert), $photoRoute.
    Added by hand (batch 25).
--}}
@php use App\Modules\FarmCases\Models\FarmCaseMessage; use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : ''; @endphp
<ol class="space-y-4">
    @foreach ($messages as $message)
        @php $mine = $message->side === ($viewer === 'farm' ? FarmCaseMessage::FARMER : FarmCaseMessage::EXPERT); $note = $message->kind === FarmCaseMessage::NOTE; @endphp
        <li @class(['rounded-xl p-4', 'bg-yellow-50 border border-dashed border-yellow-400' => $note, 'bg-emerald-50' => ! $note && $mine, 'bg-white border border-gray-200' => ! $note && ! $mine])>
            <p class="mb-1 text-xs text-gray-600"><span class="font-semibold">{{ __('farm_cases.kinds.'.$message->kind) }}</span> · {{ __('farm_cases.sides.'.$viewer.'.'.$message->side) }}@if ($viewer === 'expert' && $message->side === FarmCaseMessage::EXPERT && $message->user) ({{ $message->user->name }})@endif · {{ $time($message->created_at) }}</p>
            @if ($message->body)<p class="whitespace-pre-line break-words">{{ $message->body }}</p>@endif
            @if ($message->photos->isNotEmpty())
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($message->photos as $photo)<a href="{{ route($photoRoute, [$case, $photo]) }}" target="_blank" rel="noopener"><img src="{{ route($photoRoute, [$case, $photo]) }}" alt="{{ __('farm_cases.picture') }}" loading="lazy" class="h-28 rounded-lg border border-gray-200 object-cover"></a>@endforeach
                </div>
            @endif
            @foreach ($message->entries as $link)
                @if ($entry = $entries[$link->entry_key] ?? null)
                    <details class="mt-3 rounded-xl border border-gray-200 bg-white p-3" @if ($viewer === 'farm') open @endif>
                        <summary class="cursor-pointer font-semibold">{{ __('farm_cases.entry', ['name' => $entry->name()]) }}</summary>
                        <div class="mt-3">@include('farm_knowledge::partials.entry', ['entry' => $entry, 'dose' => true])</div>
                    </details>
                @else
                    <p class="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-900"><span class="font-semibold">{{ $link->name }}</span>: {{ __('farm_cases.entry_gone') }}</p>
                @endif
            @endforeach
        </li>
    @endforeach
</ol>
