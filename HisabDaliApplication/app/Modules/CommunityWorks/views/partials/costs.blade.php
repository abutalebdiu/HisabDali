{{-- M50.04, M51.03 The costs of a work with the button that takes one back. Needs $costs (with lines.account), $work, $to, $manage, $canOpen. Added by hand (batch 31). --}}
@php use App\Models\VoucherLine; use App\Modules\Ledger\Support\Money; use App\Modules\CommunityWorks\Support\WorkCosts; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100">@foreach ($costs as $v)
    @php $line = $v->lines->firstWhere('line_kind', VoucherLine::ACCOUNT); $label = trim((string) $line?->description) ?: (string) $line?->account?->label(); @endphp
    <li class="px-4 py-3 text-sm"><div @class(['flex justify-between gap-3', 'text-gray-500' => $v->isReversed()])>
        <span class="min-w-0"><span class="block font-medium">@if ($canOpen)<a href="{{ route('panel.expenses.show', $v) }}" class="hover:underline">{{ $label }}</a>@else{{ $label }}@endif</span>
            @if ($v->notes)<span class="block text-gray-700">{{ $v->notes }}</span>@endif
            <span class="block text-xs text-gray-600">{{ Display::date($v->voucher_date) }} · {{ Display::digits($v->number) }}@if ($v->isReversed()) · {{ __('community_works.taken_back') }}@endif</span></span>
        <span @class(['shrink-0 font-semibold tabular-nums', 'line-through' => $v->isReversed()])>{{ Money::show((int) $v->total_paisa) }}</span></div>
        @if ($manage && $v->isPosted() && WorkCosts::isOwn($v))<details class="mt-1 print:hidden"><summary class="cursor-pointer text-xs text-red-700">{{ __('community_works.undo') }}</summary><form method="POST" action="{{ $to('cost.undo', [$work, $v]) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.text name="why" :id="'why_'.$loop->index" :label="__('community_works.fields.why')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('community_works.undo') }}</button></form></details>@endif</li>
@endforeach</ul>
