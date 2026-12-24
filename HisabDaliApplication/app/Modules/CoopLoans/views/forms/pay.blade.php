{{-- M49.03 The money is handed over. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<form method="POST" action="{{ route('panel.coop_loans.pay', $loan) }}" class="card mb-4 max-w-2xl space-y-4" novalidate autocomplete="off">@csrf <input type="hidden" name="form_key" value="{{ $key }}">
    @include('coop_loans::forms.head', ['title' => __('coop_loans.pay.title')])
    <p class="text-sm text-gray-700">{{ __('coop_loans.pay.help') }}</p>
    <p class="rounded-lg bg-gray-50 px-3 py-2 text-lg font-semibold">{{ __('coop_loans.approve.total', ['sum' => Money::show($terms['total'])]) }}</p>
    <div class="grid gap-4 sm:grid-cols-2"><x-form.date name="day" :label="__('coop_loans.fields.day')" :value="$today" :max="$today" required /><x-form.select name="account_id" :label="__('coop_loans.fields.account_id')" :options="$accounts" :value="$cash" required /><x-form.date name="first_due_on" :label="__('coop_loans.fields.first_due_on')" :value="$firstDue" required /></div>
    <x-form.checkbox name="told" :label="__('coop_loans.fields.told')" />
    <x-form.text name="note" :label="__('coop_loans.fields.note')" maxlength="200" />
    <button type="submit" class="btn-primary">{{ __('coop_loans.pay.button', ['sum' => Money::show($terms['amount'])]) }}</button>
</form>
