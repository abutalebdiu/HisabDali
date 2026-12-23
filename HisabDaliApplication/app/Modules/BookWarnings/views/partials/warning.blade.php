{{-- M36.06 One thing to look at again: what it is, the sentence, the way there and the two answers. $w (BookWarning), $business, $manage. Added by hand (batch 24). --}}
@php
    use App\Modules\BookWarnings\Models\BookWarning; use App\Modules\BookWarnings\Support\WarningText; use App\Support\Display;
    $wrong = $w->state === BookWarning::WRONG;
    $over = $w->gone_at !== null;
    $answered = $w->settled_at !== null;
@endphp
<div class="flex flex-wrap items-baseline justify-between gap-2">
    <h2 class="min-w-0 break-words font-semibold">{{ WarningText::name($w) }}</h2>
    @if (! $done && $w->state === BookWarning::FRESH)<span class="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800">{{ __('book_warnings.new') }}</span>
    @elseif (! $done && $wrong)<span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">{{ __('book_warnings.to_fix') }}</span>@endif
</div>
<p class="text-xs text-gray-500">{{ __('book_warnings.kinds.'.$w->kind) }} · {{ __('book_warnings.found', ['day' => Display::date($w->found_at->copy()->timezone('Asia/Dhaka'))]) }}</p>
<p class="mt-2 text-sm text-gray-800">{{ WarningText::sentence($w, $business) }}</p>
<p class="mt-2 flex flex-wrap gap-2">
    @foreach (WarningText::links($w) as $link)<a href="{{ $link['url'] }}" class="btn-secondary !px-3 !py-1.5">{{ $link['label'] }}</a>@endforeach
</p>
@if ($answered || $over)
    <div class="mt-2 text-xs text-gray-600">
        @if ($answered)<p>{{ __('book_warnings.answered.'.$w->state, ['name' => (string) $w->settler?->name, 'day' => Display::date($w->settled_at->copy()->timezone('Asia/Dhaka'))]) }}@if ($w->note) “{{ $w->note }}”@endif</p>@endif
        @if ($over)<p>{{ __($w->lasts() ? 'book_warnings.over' : 'book_warnings.reversed') }}</p>@endif
    </div>
@endif
@if ($manage && ! $over)
    @if ($done && $w->state === BookWarning::OK)
        <form method="POST" action="{{ route('panel.book_warnings.again', $w->getKey()) }}" class="mt-3">@csrf<button type="submit" class="btn-link !px-0">{{ __('book_warnings.again') }}</button></form>
    @elseif (! $done)
        <form method="POST" action="{{ route('panel.book_warnings.settle', $w->getKey()) }}" class="mt-3">
            @csrf
            <div class="flex flex-wrap gap-2">
                <button type="submit" name="state" value="ok" class="btn-primary">{{ __($wrong ? 'book_warnings.fixed' : 'book_warnings.ok') }}</button>
                @if (! $wrong)<button type="submit" name="state" value="wrong" class="btn-secondary">{{ __('book_warnings.wrong') }}</button>@endif
            </div>
            <details class="mt-2 text-sm">
                <summary class="cursor-pointer text-gray-600">{{ __('book_warnings.more') }}</summary>
                <label for="note_{{ $w->getKey() }}" class="label mt-2">{{ __('book_warnings.fields.note') }}</label>
                <input type="text" id="note_{{ $w->getKey() }}" name="note" value="{{ $w->note }}" maxlength="200" class="input">
                <label class="mt-2 flex items-start gap-2"><input type="checkbox" name="mute" value="1" class="mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600"><span>{{ WarningText::muteLabel($w) }}</span></label>
            </details>
        </form>
    @endif
@endif
