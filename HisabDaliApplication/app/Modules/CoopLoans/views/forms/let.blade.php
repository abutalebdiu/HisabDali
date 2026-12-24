{{-- M49.03 The society lets something off. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<form method="POST" action="{{ route('panel.coop_loans.let', $loan) }}" class="card mb-4 max-w-2xl space-y-4" novalidate autocomplete="off">@csrf <input type="hidden" name="form_key" value="{{ $key }}">
    @include('coop_loans::forms.head', ['title' => __('coop_loans.let.title')])
    <p class="text-sm text-gray-700">{{ __('coop_loans.help.let') }}</p>
    <div class="grid gap-4 sm:grid-cols-2">@if ($f['charge_left'] > 0)<x-form.number name="charge" :label="__('coop_loans.fields.let_charge')" :help="__('coop_loans.show.left_charge').': '.Money::show($f['charge_left'])" />@endif<x-form.number name="loan" :label="__('coop_loans.fields.loan')" :help="__('coop_loans.show.left_loan').': '.Money::show($f['loan_left'])" /></div>
    <x-form.date name="day" :label="__('coop_loans.fields.day')" :value="$today" :max="$today" required />
    <x-form.text name="reason" :label="__('coop_loans.fields.reason')" maxlength="200" required />
    <button type="submit" class="btn-primary">{{ __('coop_loans.let.button') }}</button>
</form>
