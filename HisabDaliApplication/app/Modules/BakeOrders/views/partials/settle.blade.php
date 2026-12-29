{{-- M67.03 What happens with the money that was taken: given back, kept, or said later. Needs $of, $accounts, $cash. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<p class="text-sm">{{ __('bake_orders.off.there', ['sum' => Money::show($of['free'])]) }}</p>
@include('bake_orders::partials.money', ['name' => 'back', 'label' => __('bake_orders.fields.back')])
<x-form.number name="keep" :label="__('bake_orders.fields.keep')" :decimals="2" :help="__('bake_orders.help.keep')" />
