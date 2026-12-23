{{-- M46.04 One entry (/panel/press_stock/uses/{id}). Needs $use with everything loaded, $sees, $manages. Added by hand (batch 29). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PressStock\Support\PackQty; use App\Support\Display;
    $when = fn ($at) => Display::digits($at->setTimezone('Asia/Dhaka')->format('d-m-Y H:i')); $worth = (int) $use->lines->sum('cost_paisa');
@endphp
<x-layouts.panel :title="$use->number()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.press_stock.uses.index', ['job' => $use->job_id]) }}" class="btn-link !px-0">← {{ __('press_stock.uses.of_job', ['job' => $use->job->number()]) }}</a></p>
    <h1 @class(['text-xl font-semibold sm:text-2xl', 'line-through' => ! $use->isDone()])>{{ $use->number() }}</h1>
    <p class="mb-3 text-gray-700">{{ $use->job->name }} · {{ Display::date($use->day) }}@if (! $use->isDone()) · <span class="rounded-full bg-gray-200 px-2 py-0.5 text-sm">{{ __('press_stock.uses.undone') }}</span>@endif</p>
    <section class="card mb-4 max-w-2xl space-y-2 text-sm">
        @if ($use->own_words)<p>{{ __('press_stock.uses.own', ['words' => $use->own_words]) }}</p>@endif
        @if ($use->note)<p><span class="text-gray-600">{{ __('press_stock.fields.note') }}:</span> {{ $use->note }}</p>@endif
        @if ($use->store)<p><span class="text-gray-600">{{ __('press_stock.fields.store_id') }}:</span> {{ $use->store->name }}</p>@endif
        @if ($use->lines->isNotEmpty())
            <ul class="divide-y divide-gray-100 border-t border-gray-100">@foreach ($use->lines as $line)<li class="flex items-start justify-between gap-3 py-2"><div class="min-w-0"><p class="break-words font-medium">{{ $line->item->name }}</p>@if ($line->milli('spoilt_base') > 0)<p class="text-gray-600">{{ __('press_stock.uses.spoilt', ['qty' => PackQty::text($line->item, $line->milli('spoilt_base'))]) }}@if ($line->spoilt_words): {{ $line->spoilt_words }}@endif</p>@endif</div>
                <div class="shrink-0 text-right tabular-nums"><p class="font-semibold">{{ PackQty::text($line->item, $line->milli()) }}</p>@if ($sees && $line->cost_paisa > 0)<p class="text-gray-600">{{ Money::show($line->cost_paisa) }}</p>@endif</div></li>@endforeach</ul>
        @endif
        @if ($sees && $worth > 0)<p class="flex justify-between border-t border-gray-200 pt-2 font-semibold"><span>{{ __('press_stock.uses.worth') }}</span><span class="tabular-nums">{{ Money::show($worth) }}</span></p>@endif
        @if ($use->voucher && $sees && \App\Modules\Vouchers\Support\VoucherAccess::canView('press_use'))<p><a href="{{ route('panel.vouchers.show', $use->voucher) }}" class="underline">{{ __('press_stock.uses.voucher', ['number' => $use->voucher->number]) }}</a></p>@endif
        <p class="text-xs text-gray-600">{{ __('press_stock.uses.by', ['name' => $use->creator?->name ?? '-', 'time' => $when($use->created_at)]) }}</p>
        @if (! $use->isDone())<p class="text-xs text-gray-600">{{ __('press_stock.uses.undone_by', ['name' => $use->undoer?->name ?? '-', 'time' => $when($use->undone_at), 'reason' => $use->undo_reason]) }}</p>@endif
    </section>
    @if ($manages && $use->isDone())
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-rose-700">{{ __('press_stock.uses.undo') }}</summary>
            <form method="POST" action="{{ route('panel.press_stock.uses.undo', $use) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __('press_stock.uses.undo_help') }}</p><x-form.text name="reason" :label="__('press_stock.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary text-rose-700">{{ __('press_stock.uses.undo_button') }}</button></form></details>
    @elseif (! $use->isDone())@allowed('service.press.stock.record')<p><a href="{{ route('panel.press_stock.uses.create', ['job' => $use->job_id, 'like' => $use->getKey()]) }}" class="btn-secondary">{{ __('press_stock.uses.again') }}</a></p>@endallowed @endif
</x-layouts.panel>
