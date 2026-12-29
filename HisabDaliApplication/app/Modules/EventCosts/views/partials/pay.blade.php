{{-- M68.04 Paid now, owed or a part, from where, on which day, receipt. Needs $accounts, $account, $today; $onlyNow (own people are paid at once) is handled by the script of the form. Added by hand (batch 40). --}}
@php use App\Modules\EventCosts\Requests\EventCostRequest; $paid = old('paid', 'all'); @endphp
<fieldset><legend class="label">{{ __('event_costs.fields.paid') }}</legend>
    <div class="grid gap-2 sm:grid-cols-3">@foreach (EventCostRequest::PAID as $one)<label class="flex min-h-12 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="paid" value="{{ $one }}" class="h-5 w-5 text-emerald-600" @checked($paid === $one)> {{ __('event_costs.paid.'.$one) }}</label>@endforeach</div>
    @error('paid')<p class="error">{{ $message }}</p>@enderror</fieldset>
<div data-paid="part"><x-form.number name="paid_now" :label="__('event_costs.fields.paid_now')" /></div>
<div data-paid="all part"><x-form.select name="account_id" :label="__('event_costs.fields.account_id')" :options="$accounts" :value="$account" /></div>
<x-form.date name="day" :label="__('event_costs.fields.day')" :value="$today" required />
<details @if (filled(old('note')) || filled(old('receipt_no')) || $errors->hasAny(['note', 'receipt_no', 'photo'])) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('event_costs.form.more') }}</summary>
    <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="receipt_no" :label="__('event_costs.fields.receipt_no')" maxlength="40" /><x-form.text name="note" :label="__('event_costs.fields.note')" maxlength="200" />
        <div class="sm:col-span-2"><label for="cost_photo" class="label">{{ __('event_costs.fields.photo') }}</label><input type="file" id="cost_photo" name="photo" accept="image/*" class="input">@error('photo')<p class="error">{{ $message }}</p>@enderror</div></div></details>
