{{-- M46.04 One entry in a list. Needs $use (lines with items; job when $with_job), $sees, $with_job. Added by hand (batch 29). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\PressStock\Support\PackQty; use App\Support\Display; @endphp
<li><a href="{{ route('panel.press_stock.uses.show', $use) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
    <span class="min-w-0"><span @class(['block break-words', 'line-through text-gray-600' => ! $use->isDone()])>{{ $use->lines->map(fn ($l) => $l->item->name.' '.PackQty::text($l->item, $l->milli()))->push($use->own_words ? __('press_stock.uses.own', ['words' => $use->own_words]) : null)->filter()->implode(', ') }}</span>
        <span class="block text-xs text-gray-600">{{ $use->number() }} · {{ Display::date($use->day) }}@if ($with_job) · {{ $use->job->number() }}, {{ $use->job->name }}@endif @if (! $use->isDone()) · {{ __('press_stock.uses.undone') }}@endif</span></span>
    @if ($sees && $use->isDone() && $use->lines->sum('cost_paisa') > 0)<span class="shrink-0 tabular-nums">{{ Money::show((int) $use->lines->sum('cost_paisa')) }}</span>@endif
</a></li>
