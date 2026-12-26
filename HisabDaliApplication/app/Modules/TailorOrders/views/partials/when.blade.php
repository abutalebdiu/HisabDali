{{-- M62.02 Days, urgent charge, discount and a note, for a new order and a change. Needs $order (null = new). Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; $taka = fn (?int $paisa) => $paisa ? rtrim(rtrim(Money::toTaka($paisa), '0'), '.') : null; @endphp
<div class="grid gap-3 sm:grid-cols-2">
    <x-form.date name="due_on" :label="__('tailor_orders.fields.due_on')" :value="$order?->due_on->toDateString()" :help="$order ? null : __('tailor_orders.form.due_help')" />
    <x-form.date name="trial_on" :label="__('tailor_orders.fields.trial_on')" :value="$order?->trial_on?->toDateString()" :help="__('tailor_orders.form.trial_help')" />
</div>
<div class="mt-2 grid grid-cols-2 items-start gap-3"><x-form.checkbox name="urgent" :label="__('tailor_orders.fields.urgent')" :checked="(bool) $order?->urgent" /><x-form.number name="urgent_sum" :label="__('tailor_orders.fields.urgent_sum')" :value="$taka($order?->urgent_paisa)" /></div>
<details class="mt-3" @if ($errors->hasAny(['discount_value', 'notes']) || filled(old('discount_value')) || $order?->discount_paisa || filled($order?->notes)) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('tailor_orders.form.discount_note') }}</summary>
    <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="discount_value" :label="__('tailor_orders.fields.discount_value')" :value="$order?->discount_value === null ? null : rtrim(rtrim((string) $order->discount_value, '0'), '.')" /><x-form.select name="discount_type" :label="__('tailor_orders.fields.discount_type')" :options="__('tailor_orders.discount_types')" :value="$order?->discount_type ?? 'amount'" /></div>
    <p class="help">{{ __('tailor_orders.form.discount_help') }}</p>
    <div class="mt-2"><x-form.textarea name="notes" :label="__('tailor_orders.fields.notes')" :value="$order?->notes" maxlength="500" /></div>
</details>
