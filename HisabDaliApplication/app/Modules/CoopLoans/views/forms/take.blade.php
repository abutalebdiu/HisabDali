{{-- M49.03 An instalment comes. The sum expected stands ready and can be changed. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; $ask = $f['due'] > 0 ? $f['due'] : ($f['next']['left'] ?? $f['left']); @endphp
<form method="POST" action="{{ route('panel.coop_loans.take', $loan) }}" class="card mb-4 max-w-2xl space-y-4" novalidate autocomplete="off">@csrf <input type="hidden" name="form_key" value="{{ $key }}">
    @include('coop_loans::forms.head', ['title' => __('coop_loans.take.title')])
    <x-form.number name="sum" :label="__('coop_loans.fields.sum')" :value="Money::toTaka($ask)" :help="__('coop_loans.take.help').' '.__('coop_loans.take.most', ['sum' => Money::show($f['left'])])" required />
    <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="account_id" :label="__('coop_loans.fields.account_in')" :options="$accounts" :value="$cash" required /><x-form.date name="day" :label="__('coop_loans.fields.day')" :value="$today" :max="$today" required /></div>
    <x-form.text name="note" :label="__('coop_loans.fields.note')" maxlength="200" />
    <button type="submit" class="btn-primary">{{ __('coop_loans.take.button') }}</button>
</form>
