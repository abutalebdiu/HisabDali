{{-- M45.03 Name, mobile, trade, wage. Needs $w (Worker or null), $mobile. Added by hand (batch 28). --}}
@php use App\Modules\ConLabour\Support\ConLabourSettings; use App\Modules\Ledger\Support\Money; $trades = ConLabourSettings::tradeOptions(); if ($w?->skill && ! isset($trades[$w->skill])) { $trades = [$w->skill => ConLabourSettings::tradeLabel($w->skill)] + $trades; } @endphp
<div class="grid gap-3 sm:grid-cols-2">
    <x-form.text name="name" :label="__('con_labour.fields.name')" :value="$w?->name()" maxlength="100" required />
    <x-form.mobile name="mobile" :label="__('con_labour.fields.mobile')" :value="$w?->party?->mobile" />
    <x-form.select name="trade" :label="__('con_labour.fields.trade')" :options="$trades" :value="$w?->skill" required />
    <x-form.number name="rate" :label="__('con_labour.fields.rate')" :value="$w?->daily_rate_paisa ? Money::toTaka((int) $w->daily_rate_paisa) : null" :help="__('con_labour.workers.rate_help')" />
    <div class="sm:col-span-2"><x-form.text name="note" :label="__('con_labour.fields.note')" :value="$w?->note" maxlength="200" /></div>
</div>
