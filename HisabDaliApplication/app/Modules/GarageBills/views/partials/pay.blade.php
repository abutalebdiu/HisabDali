{{-- M84.03 Money for a job, before or after the bill. Needs $job, $key, $accounts, $cash, $title, $button, $sum (paisa to begin with, or null), $help. Added by hand (batch 47). --}}
<form method="POST" action="{{ route('panel.garage_bills.take', $job) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
    <h2 class="font-semibold">{{ $title }}</h2>
    <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('garage_bills.fields.back')" :value="$sum ? \App\Modules\Ledger\Support\Money::toTaka($sum) : null" /><x-form.select name="account_id" :label="__('garage_bills.fields.account_id')" :options="$accounts" :value="$cash" /></div>
    @if ($help)<p class="help">{{ $help }}</p>@endif
    <button type="submit" class="btn-primary mt-3 w-full !py-3 sm:w-auto">{{ $button }}</button></form>
