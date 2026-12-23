{{-- M45.02 One cost of a site (/panel/con_costs/{voucher}). Needs $voucher, $project, $row (the machine, null), $whole, $manages, $opens. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $en = app()->getLocale() === 'en'; @endphp
<x-layouts.panel :title="__('con_costs.show.title', ['number' => $voucher->number])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_costs.index', ['project' => $project->getKey()]) }}" class="btn-link !px-0">← {{ $project->name }}</a></p>
    <h1 @class(['text-xl font-semibold sm:text-2xl', 'line-through' => ! $voucher->isPosted()])>{{ __('con_costs.show.title', ['number' => $voucher->number]) }}</h1>
    <p class="mb-3 text-gray-700">{{ $project->label() }} · {{ Display::date($voucher->voucher_date) }}@if (! $voucher->isPosted()) · <span class="rounded-full bg-gray-200 px-2 py-0.5 text-sm">{{ __('con_costs.show.undone') }}</span>@endif</p>
    <section class="card mb-4 max-w-2xl space-y-2 text-sm">
        <ul class="divide-y divide-gray-100">@foreach ($voucher->lines->where('line_kind', 'account') as $line)<li class="flex items-start justify-between gap-3 py-2"><div class="min-w-0"><p class="break-words font-medium">{{ $line->description ?: ($en ? $line->account?->name_en : $line->account?->name_bn) }}</p>@if ($line->description)<p class="text-gray-600">{{ $en ? $line->account?->name_en : $line->account?->name_bn }}</p>@endif</div><span class="shrink-0 font-semibold tabular-nums">{{ Money::show((int) $line->amount_paisa) }}</span></li>@endforeach</ul>
        @if ($row)<p><span class="text-gray-600">{{ __('con_costs.form.machine') }}:</span> {{ $row->machineLabel() }}@if ($row->timeText()) · {{ $row->timeText() }}@endif @if ($row->rate_paisa) · {{ __('con_costs.show.rate', ['rate' => Money::show($row->rate_paisa), 'per' => __('con_costs.per.'.$row->per)]) }}@endif</p>@endif
        <p><span class="text-gray-600">{{ __('con_costs.show.paid') }}:</span> <span class="tabular-nums">{{ Money::show((int) $voucher->paid_paisa) }}</span>@if ($voucher->duePaisa() > 0) · <span class="font-medium text-rose-700">{{ __('con_costs.show.due') }}: {{ Money::show($voucher->duePaisa()) }}</span>@endif</p>
        @if ($voucher->party)<p><span class="text-gray-600">{{ __('con_costs.fields.party_id') }}:</span> {{ $voucher->party->name }}</p>@endif
        @if (filled($voucher->metaValue('receipt_no')))<p><span class="text-gray-600">{{ __('con_costs.fields.receipt_no') }}:</span> {{ $voucher->metaValue('receipt_no') }}</p>@endif
        @if (filled($voucher->notes))<p><span class="text-gray-600">{{ __('con_costs.fields.note') }}:</span> {{ $voucher->notes }}</p>@endif
        <p class="text-xs text-gray-600">{{ __('con_costs.show.by', ['name' => $voucher->creator?->name ?? '-']) }}</p>
        @if (! $voucher->isPosted())<p class="text-xs text-gray-600">{{ __('con_costs.show.undone_why', ['name' => $voucher->reverser?->name ?? '-', 'reason' => $voucher->reversal_reason]) }}</p>@endif
        @if ($opens)<p><a href="{{ route('panel.vouchers.show', $voucher) }}" class="underline">{{ __('con_costs.show.voucher') }}</a></p>@endif
    </section>
    @if (! $whole)<p class="max-w-2xl text-sm text-gray-600">{{ __('con_costs.show.not_whole') }}</p>@endif
    @if ($manages)
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-rose-700">{{ __('con_costs.show.undo') }}</summary>
            <form method="POST" action="{{ route('panel.con_costs.undo', $voucher) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __('con_costs.show.undo_help') }}</p><x-form.text name="reason" :label="__('con_costs.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary text-rose-700">{{ __('con_costs.show.undo_button') }}</button></form>
        </details>
    @endif
</x-layouts.panel>
