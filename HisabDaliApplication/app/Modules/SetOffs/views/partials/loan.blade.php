{{-- M57.06 On the page of a dadon: its giver owes for goods too, so the two can be set off. Needs $loan. Added by hand (batch 35). --}}
@php $setOffOwed = \App\Modules\Parties\Support\PartyBalances::receivable((string) $loan->business_id, (string) $loan->party_id); @endphp
@if ($setOffOwed > 0)<a href="{{ route('panel.set_offs.create', ['party' => $loan->party_id]) }}" class="btn-secondary">{{ __('set_offs.from_loan', ['sum' => \App\Modules\Ledger\Support\Money::show($setOffOwed)]) }}</a>@endif
