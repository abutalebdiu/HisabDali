{{-- M49.03 Everything is paid at once, with a part of the charge let off on wish. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<form method="POST" action="{{ route('panel.coop_loans.close', $loan) }}" class="card mb-4 max-w-2xl space-y-4" novalidate autocomplete="off">@csrf <input type="hidden" name="form_key" value="{{ $key }}">
    @include('coop_loans::forms.head', ['title' => __('coop_loans.take.all_title')])
    @error('sum')<p class="error" role="alert">{{ $message }}</p>@enderror
    <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3"><div><dt class="text-gray-600">{{ __('coop_loans.show.left_loan') }}</dt><dd class="font-semibold">{{ Money::show($f['loan_left']) }}</dd></div><div><dt class="text-gray-600">{{ __('coop_loans.show.left_charge') }}</dt><dd class="font-semibold">{{ Money::show($f['charge_left']) }}</dd></div><div><dt class="text-gray-600">{{ __('coop_loans.show.left') }}</dt><dd class="text-lg font-bold">{{ Money::show($f['left']) }}</dd></div></dl>
    @if ($f['charge_left'] > 0)<x-form.number name="let_charge" :label="__('coop_loans.fields.let_charge')" :help="__('coop_loans.help.let_charge')" /><x-form.text name="reason" :label="__('coop_loans.fields.reason')" maxlength="200" />@endif
    <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="account_id" :label="__('coop_loans.fields.account_in')" :options="$accounts" :value="$cash" required /><x-form.date name="day" :label="__('coop_loans.fields.day')" :value="$today" :max="$today" required /></div>
    <button type="submit" class="btn-primary">{{ __('coop_loans.take.all_button') }}</button>
</form>
