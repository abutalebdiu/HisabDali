{{-- M63.04, M63.05 A person: chosen, or new by name and mobile. Needs $people. Added by hand (batch 38). --}}
<p class="help">{{ __('used_phones.form.choose') }}</p>
<x-form.select name="party_id" :label="$label ?? __('used_phones.fields.party_id')" :options="$people" :value="$chosen ?? null" />
<div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('used_phones.fields.name')" maxlength="100" /><x-form.mobile name="mobile" :label="__('used_phones.fields.mobile')" /></div>
@if ($errors->has('same_person'))<x-form.checkbox name="same_person" :label="__('used_phones.form.same')" />@endif
