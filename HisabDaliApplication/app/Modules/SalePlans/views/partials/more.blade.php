{{-- M63.05 Guarantor, days to remind before, note. Needs $people; $plan or null. Added by hand (batch 38). --}}
@php use App\Modules\SalePlans\Support\PlanSettings; @endphp
<p class="help">{{ __('sale_plans.form.guarantor_help') }}</p>
<x-form.select name="guarantor[party_id]" :label="__('sale_plans.fields.guarantor')" :options="$people" :value="$plan?->guarantor_id" />
<div class="grid gap-3 sm:grid-cols-2"><x-form.text name="guarantor[name]" :label="__('sale_plans.fields.guarantor_name')" maxlength="100" /><x-form.mobile name="guarantor[mobile]" :label="__('sale_plans.fields.guarantor_mobile')" /></div>
@if ($errors->has('guarantor.same_person'))<x-form.checkbox name="guarantor[same_person]" :label="__('used_phones.form.same')" />@endif
<x-form.number name="remind_days" :label="__('sale_plans.fields.remind_days')" :value="$plan?->remind_days ?? PlanSettings::get('remind_days')" :decimals="0" />
<x-form.textarea name="note" :label="__('sale_plans.fields.note')" :value="$plan?->note" maxlength="500" rows="2" />
