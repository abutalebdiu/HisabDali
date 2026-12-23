{{-- M45.04 One paper of materials (/panel/con_materials/papers/{id}). Needs $paper with everything loaded, $sees, $manages. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\StockQty; use App\Support\Access\CurrentBusiness; use App\Support\Display; $business = CurrentBusiness::get();
    $when = fn ($at) => Display::digits($at->setTimezone('Asia/Dhaka')->format('d-m-Y H:i')); $text = fn ($line, $n) => StockQty::text($line->item, (string) $n, $business); $trim = fn ($n) => Display::quantity($n);
@endphp
<x-layouts.panel :title="$paper->number()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_materials.site', $paper->project) }}" class="btn-link !px-0">← {{ $paper->project->name }}</a></p>
    <h1 @class(['text-xl font-semibold sm:text-2xl', 'line-through' => ! $paper->isDone()])>{{ $paper->number() }}</h1>
    <p class="mb-3 text-gray-700">{{ __('con_materials.kinds.'.$paper->kind) }} · {{ Display::date($paper->day) }}@if (! $paper->isDone()) · <span class="rounded-full bg-gray-200 px-2 py-0.5 text-sm">{{ __('con_materials.papers.undone') }}</span>@endif</p>

    <section class="card mb-4 max-w-2xl space-y-2 text-sm">
        <p class="font-medium">{{ $paper->isCarried() ? __('con_materials.papers.from_to', ['from' => $paper->fromStore->name, 'to' => $paper->toStore->name]) : $paper->project->name }}</p>
        @foreach (['carried_by', 'vehicle', 'note', 'loss_reason'] as $field)@if (filled($paper->$field))<p><span class="text-gray-600">{{ __('con_materials.fields.'.$field) }}:</span> {{ $paper->$field }}</p>@endif @endforeach
        <ul class="divide-y divide-gray-100 border-t border-gray-100">
            @foreach ($paper->lines as $line)
                <li class="flex items-start justify-between gap-3 py-2"><div class="min-w-0"><p class="break-words font-medium">{{ $line->item->name }}</p>@if ($paper->kind === 'count')<p class="text-gray-600">{{ __('con_materials.papers.counted', ['book' => $text($line, $line->book_base), 'counted' => $text($line, $line->counted_base)]) }}@if ($line->part !== 'same') · {{ __('con_materials.papers.part.'.$line->part) }}@endif</p>@endif</div>
                    <div class="shrink-0 text-right tabular-nums"><p class="font-semibold">@if ($line->part === 'same'){{ __('con_materials.papers.same') }}@else{{ $trim($line->qty) }} {{ app()->getLocale() === 'en' ? $line->unit->symbol_en : $line->unit->symbol_bn }}@endif</p>@if ($sees && $line->cost_paisa > 0)<p class="text-gray-600">{{ Money::show($line->cost_paisa) }}</p>@endif</div></li>
            @endforeach
        </ul>
        @if ($sees && $paper->lines->sum('cost_paisa') > 0)<p class="flex justify-between border-t border-gray-200 pt-2 font-semibold"><span>{{ __('con_materials.papers.worth') }}</span><span class="tabular-nums">{{ Money::show((int) $paper->lines->sum('cost_paisa')) }}</span></p>@endif
        @if ($paper->voucher && \App\Modules\Vouchers\Support\VoucherAccess::canView('con_material') && $sees)<p><a href="{{ route('panel.vouchers.show', $paper->voucher) }}" class="underline">{{ __('con_materials.papers.voucher', ['number' => $paper->voucher->number]) }}</a></p>@endif
        @if ($paper->parent)<p><a href="{{ route('panel.con_materials.papers.show', $paper->parent) }}" class="underline">{{ __('con_materials.papers.of_send', ['paper' => $paper->parent->number()]) }}</a></p>@endif
        @if ($paper->usedAtOnce)<p><a href="{{ route('panel.con_materials.papers.show', $paper->usedAtOnce) }}" class="underline">{{ __('con_materials.papers.used_too', ['paper' => $paper->usedAtOnce->number()]) }}</a>@if (! $paper->usedAtOnce->isDone()) ({{ __('con_materials.papers.undone') }})@endif</p>@endif
        <p class="text-xs text-gray-600">{{ __('con_materials.papers.by', ['name' => $paper->creator?->name ?? '-', 'time' => $when($paper->created_at)]) }}</p>
        @if (! $paper->isDone())<p class="text-xs text-gray-600">{{ __('con_materials.papers.undone_by', ['name' => $paper->undoer?->name ?? '-', 'time' => $when($paper->undone_at), 'reason' => $paper->undo_reason]) }}</p>@endif
    </section>

    @if ($paper->isCarried())<p class="mb-4"><a href="{{ route('panel.con_materials.papers.print', $paper) }}" target="_blank" rel="noopener" class="btn-secondary">{{ __('con_materials.papers.print') }}</a></p>@endif
    @if ($manages && $paper->isDone())
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-rose-700">{{ __('con_materials.papers.undo') }}</summary>
            <form method="POST" action="{{ route('panel.con_materials.papers.undo', $paper) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __('con_materials.papers.undo_help') }}</p><x-form.text name="reason" :label="__('con_materials.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary text-rose-700">{{ __('con_materials.papers.undo_button') }}</button></form>
        </details>
    @endif
</x-layouts.panel>
