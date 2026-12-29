{{-- M71.01 The customer: chosen, or new by name and mobile; for a quote a name is enough. Needs $people, $chosen or null, $quote; $name or null. Added by hand (batch 42). --}}
<p class="help">{{ __('furniture_orders.form.choose') }} @if ($quote){{ __('furniture_orders.form.choose_quote') }}@endif</p>
@if ($people !== [])<x-form.select name="party_id" :label="__('furniture_orders.fields.party_id')" :options="$people" :value="$chosen ?? null" />@else @error('party_id')<p class="error">{{ $message }}</p>@enderror @endif
<div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('furniture_orders.fields.name')" :value="$name ?? null" maxlength="100" /><x-form.mobile name="mobile" :label="__('furniture_orders.fields.mobile')" /></div>
@if ($errors->has('same_person') || old('same_person'))<x-form.checkbox name="same_person" :label="__('furniture_orders.form.same')" />@endif
