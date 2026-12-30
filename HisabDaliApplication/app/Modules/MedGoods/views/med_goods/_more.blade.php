{{-- M83.01 What is seldom needed, folded away. Needs $med. Added by hand (batch 46). --}}
<details class="card" @if ($errors->hasAny(['shelf', 'code', 'low_stock_qty', 'expiry_days', 'note']) || $med->exists) open @endif>
    <summary class="cursor-pointer font-semibold">{{ __('med_goods.form.more') }}</summary>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <x-form.text name="shelf" :label="__('med_goods.fields.shelf')" :value="$med->shelf" maxlength="40" />
        <x-form.text name="code" :label="__('med_goods.fields.code')" :value="$med->item?->code" maxlength="40" />
        <x-form.number name="low_stock_qty" :label="__('med_goods.fields.low_stock_qty')" :value="$med->item?->low_stock_qty === null ? null : (int) $med->item->low_stock_qty" :decimals="0" />
        <x-form.number name="expiry_days" :label="__('med_goods.fields.expiry_days')" :value="$med->good?->expiry_days" :decimals="0" :help="__('med_goods.help.expiry_days')" />
        <x-form.checkbox name="keep_cool" :label="__('med_goods.fields.keep_cool')" :checked="(bool) $med->good?->keep_cool" />
        <x-form.textarea name="note" :label="__('med_goods.fields.note')" :value="$med->good?->note" maxlength="500" />
    </div>
</details>
