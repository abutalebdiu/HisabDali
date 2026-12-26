{{-- M62.01 What new sizes cost and when the shop wants to know that few are left. Needs $good (its prices are offered, or a new good). Written by hand (batch 37). --}}
<section class="card space-y-4">
    <h2 class="font-semibold">{{ __('cloth_goods.form.price') }}</h2>
    <div class="grid gap-4 sm:grid-cols-3">
        <x-form.number name="sell_price" :label="__('cloth_goods.fields.sell_price')" :value="$good->sell_price" :decimals="2" />
        <x-form.number name="buy_price" :label="__('cloth_goods.fields.buy_price')" :value="$good->buy_price" :decimals="2" />
        <x-form.number name="low_stock_qty" :label="__('cloth_goods.fields.low_stock_qty')" :decimals="3" :help="__('cloth_goods.help.low_stock_qty')" />
    </div>
    <x-form.checkbox name="codes" :label="__('cloth_goods.fields.codes')" :help="__('cloth_goods.help.codes')" />
</section>
