{{-- M79.06 How an advance comes back: in so many months, or so much a month. Needs $thisMonth, $values (months, instalment, first_month or empty). Added by hand (batch 19). --}}
@php $by = old('plan_by', isset($values['instalment']) ? 'amount' : 'months'); @endphp
<fieldset class="sm:col-span-2">
    <legend class="label">{{ __('staff_advances.fields.plan_by') }}</legend>
    <div class="grid gap-3 sm:grid-cols-2">
        <div class="rounded-lg border border-gray-200 p-3"><label class="mb-2 flex items-center gap-2 text-sm"><input type="radio" name="plan_by" value="months" @checked($by === 'months')> {{ __('staff_advances.plan_ways.months') }}</label>
            <x-form.number name="months" :label="__('staff_advances.fields.months')" :value="$values['months'] ?? null" :decimals="0" :help="__('staff_advances.help.months')" /></div>
        <div class="rounded-lg border border-gray-200 p-3"><label class="mb-2 flex items-center gap-2 text-sm"><input type="radio" name="plan_by" value="amount" @checked($by === 'amount')> {{ __('staff_advances.plan_ways.amount') }}</label>
            <x-form.number name="instalment" :label="__('staff_advances.fields.instalment')" :value="$values['instalment'] ?? null" /></div>
    </div>
</fieldset>
<x-form.text type="month" name="first_month" :label="__('staff_advances.fields.first_month')" :value="$values['first_month'] ?? $thisMonth" required />
