{{-- M49.03 What the member pays back, in taka. Needs $terms (LoanTerms::of) and $loan. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
    <div><dt class="text-gray-600">{{ __('coop_loans.terms.amount') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($terms['amount']) }}</dd></div>
    <div><dt class="text-gray-600">{{ $loan->charge_kind === 'percent' ? __('coop_loans.terms.charge_percent', ['p' => Display::number($loan->charge_bp / 100)]) : __('coop_loans.terms.charge') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($terms['charge']) }}</dd></div>
    <div><dt class="text-gray-600">{{ __('coop_loans.terms.total') }}</dt><dd class="text-lg font-bold tabular-nums">{{ Money::show($terms['total']) }}</dd></div>
</dl>
<p class="mt-2 text-sm text-gray-800">@if ($terms['count'] === 1){{ __('coop_loans.terms.once', ['sum' => Money::show($terms['last'])]) }}@else{{ __('coop_loans.terms.plan', ['freq' => __('coop_loans.freq.'.$terms['freq']), 'n' => Display::number($terms['count']), 'each' => Money::show($terms['each'])]) }}@if ($terms['last'] !== $terms['each']), {{ __('coop_loans.terms.last', ['sum' => Money::show($terms['last'])]) }}@endif @endif</p>
