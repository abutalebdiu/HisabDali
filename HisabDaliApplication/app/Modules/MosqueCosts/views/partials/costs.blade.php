{{-- M48.04 A list of costs with the button that takes one back. Needs $costs (with lines.account), $manage, $canOpen; $names (funds) and $showProject on wish. Added by hand (batch 30). --}}
@php use App\Models\VoucherLine; use App\Modules\Ledger\Support\Money; use App\Modules\MosqueCosts\Support\Costs; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100">@foreach ($costs as $v)
    @php $line = $v->lines->firstWhere('line_kind', VoucherLine::ACCOUNT); $label = trim((string) $line?->description) ?: (string) $line?->account?->label(); @endphp
    <li class="px-4 py-3 text-sm"><div @class(['flex justify-between gap-3', 'text-gray-500' => $v->isReversed()])>
        <span class="min-w-0"><span class="block font-medium">@if ($canOpen)<a href="{{ route('panel.expenses.show', $v) }}" class="hover:underline">{{ $label }}</a>@else{{ $label }}@endif</span>
            @if ($v->notes)<span class="block text-gray-700">{{ $v->notes }}</span>@endif
            <span class="block text-xs text-gray-600">{{ Display::date($v->voucher_date) }} · {{ Display::digits($v->number) }}@if ($v->fund_id && isset($names[$v->fund_id])) · {{ $names[$v->fund_id] }}@endif @if (($showProject ?? false) && $v->operation) · {{ $v->operation->title }}@endif @if ($v->isReversed()) · {{ __('mosque_costs.taken_back') }}@endif</span></span>
        <span @class(['shrink-0 font-semibold tabular-nums', 'line-through' => $v->isReversed()])>{{ Money::show((int) $v->total_paisa) }}</span></div>
        @if ($manage && $v->isPosted() && Costs::isOwn($v))<details class="mt-1 print:hidden"><summary class="cursor-pointer text-xs text-red-700">{{ __('mosque_costs.undo') }}</summary><form method="POST" action="{{ route('panel.mosque_costs.undo', $v) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.text name="why" :id="'why_'.$loop->index" :label="__('mosque_costs.fields.why')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('mosque_costs.undo') }}</button></form></details>@endif</li>
@endforeach</ul>
