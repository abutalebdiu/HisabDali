{{-- M74.04 One rate. Needs $r, $word (now, later, old), $named (with the teacher), $manage. Added by hand (batch 44). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<li @class(['flex items-center justify-between gap-3 py-2', 'text-gray-500' => $word === 'old'])>
    <span class="min-w-0"><span class="block font-medium">@if ($named){{ $r->teacher?->name() }} · @endif{{ $r->place() }}</span>
        <span class="block text-sm text-gray-600">{{ __('edu_pay.rates.from', ['day' => Display::date($r->starts_on)]) }}@if ($word !== 'now') · {{ __('edu_pay.rates.'.$word) }}@endif @if ($r->note) · {{ $r->note }}@endif</span></span>
    <span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ $r->amount_paisa === 0 ? __('edu_pay.rates.ended') : Money::show($r->amount_paisa) }}</span>@if ($r->amount_paisa > 0)<span class="block text-sm text-gray-600">{{ __('edu_pay.rates.per.'.$r->kind) }}</span>@endif
        @if ($manage)<a href="{{ route('panel.coaching_pay.rates.edit', $r) }}" class="btn-link !px-0 text-sm">{{ __('ui.edit') }}</a>@endif</span>
</li>
