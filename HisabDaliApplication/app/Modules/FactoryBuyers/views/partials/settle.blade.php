{{-- M70.05 What happens with money that is over: given back, kept, or said later. Needs $sum, $accounts, $cash. Added by hand (batch 42). --}}
<p class="text-sm">{{ __('factory_buyers.off.there', ['sum' => \App\Modules\Ledger\Support\Money::show($sum)]) }}</p>
@include('factory_buyers::partials.money', ['name' => 'back', 'label' => __('factory_buyers.fields.back')])
<x-form.number name="keep" :label="__('factory_buyers.fields.keep')" :decimals="2" :help="__('factory_buyers.help.keep')" />
