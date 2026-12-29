{{-- M68.04 One cost of an event, or own goods used (/panel/event_costs/{voucher}). Needs $voucher, $booking, $hire, $photo, $mayUndo. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $use = $voucher->voucher_type === 'event_use'; $en = app()->getLocale() === 'en'; $lines = $voucher->lines->where('line_kind', $use ? 'item' : 'account'); $sums = ! $use || ! \App\Modules\EventCosts\Support\EventSums::hidesStock(); @endphp
<x-layouts.panel :title="__('event_costs.show.title', ['number' => $voucher->number])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.event_costs.event', $booking) }}" class="btn-link !px-0">← {{ $booking->title }}</a></p>
    <h1 @class(['text-xl font-semibold sm:text-2xl', 'line-through' => ! $voucher->isPosted()])>{{ __('event_costs.show.title', ['number' => $voucher->number]) }}</h1>
    <p class="mb-3 text-gray-700">{{ __('event_costs.'.($use ? 'use.title' : 'kinds.'.\App\Modules\EventCosts\Support\EventSums::kind((string) $lines->first()?->account?->code))) }} · {{ Display::date($voucher->voucher_date) }}@if (! $voucher->isPosted()) · <span class="rounded-full bg-gray-200 px-2 py-0.5 text-sm">{{ __('event_costs.show.undone') }}</span>@endif</p>
    @foreach (['form', 'reason', 'back'] as $f)@error($f)<p class="alert-error max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <section class="card mb-4 max-w-2xl space-y-2 text-sm">
        <ul class="divide-y divide-gray-100">@foreach ($lines as $line)<li class="flex justify-between gap-3 py-2"><span class="min-w-0 break-words">{{ $use ? $line->item?->name.' · '.Display::quantity($line->qty).' '.($en ? $line->unit?->name_en : $line->unit?->name_bn) : ($line->description ?: $line->account?->label()) }}</span>@if ($sums)<span class="shrink-0 font-semibold tabular-nums">{{ Money::show((int) $line->amount_paisa) }}</span>@endif</li>@endforeach</ul>
        @if ($sums)<p class="flex justify-between gap-3 border-t border-gray-200 pt-2 font-semibold"><span>{{ __('event_costs.show.total') }}</span><span class="tabular-nums">{{ Money::show((int) $voucher->total_paisa) }}</span></p>@endif
        @unless ($use)<p><span class="text-gray-600">{{ __('event_costs.show.paid') }}:</span> <span class="tabular-nums">{{ Money::show((int) $voucher->paid_paisa) }}</span>@if ($voucher->duePaisa() > 0) · <span class="font-medium text-rose-700">{{ __('event_costs.owed_then') }}: {{ Money::show($voucher->duePaisa()) }}</span>@endif</p>@endunless
        @if ($hire)<p>{{ $hire->label() }}@if ($hire->back_on) · {{ __('event_costs.hire.by', ['day' => Display::date($hire->back_on)]) }}@endif</p>@endif
        @if ($voucher->party)<p><span class="text-gray-600">{{ __('event_costs.fields.party_id') }}:</span> {{ $voucher->party->name }}</p>@endif
        @if (filled($voucher->metaValue('receipt_no')))<p><span class="text-gray-600">{{ __('event_costs.fields.receipt_no') }}:</span> {{ $voucher->metaValue('receipt_no') }}</p>@endif
        @if (filled($voucher->notes))<p><span class="text-gray-600">{{ __('event_costs.fields.note') }}:</span> {{ $voucher->notes }}</p>@endif
        @if ($photo)<a href="{{ route('panel.event_costs.receipt', $voucher) }}" target="_blank" rel="noopener"><img src="{{ route('panel.event_costs.receipt', $voucher) }}" alt="{{ __('event_costs.fields.photo') }}" class="max-h-80 rounded-lg border border-gray-200" loading="lazy"></a>@endif
        <p class="text-xs text-gray-600">{{ __('event_costs.show.by', ['name' => $voucher->creator?->name ?? '-']) }}@if (! $voucher->isPosted()) · {{ __('event_costs.show.undone_why', ['name' => $voucher->reverser?->name ?? '-', 'reason' => $voucher->reversal_reason]) }}@endif</p>
    </section>
    @if ($mayUndo)
        @if ($use)<details class="card mb-4 max-w-2xl" @if ($errors->hasAny(['back', 'back.*'])) open @endif><summary class="cursor-pointer font-medium text-emerald-800">{{ __('event_costs.use.came_back') }}</summary>
            <form method="POST" action="{{ route('panel.event_costs.back', $voucher) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="help">{{ __('event_costs.use.back_help') }}</p>
                @foreach ($lines as $line)<x-form.number :name="'back['.$line->getKey().']'" :label="$line->item?->name.' ('.($en ? $line->unit?->name_en : $line->unit?->name_bn).')'" />@endforeach
                <button type="submit" class="btn-secondary">{{ __('event_costs.use.back_save') }}</button></form></details>@endif
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-rose-700">{{ __('event_costs.show.undo') }}</summary>
            <form method="POST" action="{{ route('panel.event_costs.undo', $voucher) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __('event_costs.show.undo_help') }}</p><x-form.text name="reason" :label="__('event_costs.fields.reason')" maxlength="250" required /><button type="submit" class="btn-danger">{{ __('event_costs.show.undo') }}</button></form></details>
    @endif
</x-layouts.panel>
