{{-- M66.01 Printed price, percent off and selling price. Needs $good; $sellHelp. Written by hand (batch 39). --}}
<x-form.number name="printed" :label="__('book_goods.fields.printed')" :value="$good->printed_paisa ? \App\Modules\Stock\Support\Num::taka($good->printed_paisa) : null" :decimals="2" />
<x-form.number name="off_percent" :label="__('book_goods.fields.off_percent')" :decimals="2" />
<x-form.number name="sell_price" :label="__('book_goods.fields.sell_price')" :decimals="2" :help="$sellHelp" />
