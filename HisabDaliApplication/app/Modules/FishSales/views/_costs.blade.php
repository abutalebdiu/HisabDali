{{-- M85.04 Net, labour, ice, carriage paid by oneself. Needs $payments, $payment. Added by hand (batch 47). --}}
<div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
    @foreach (array_keys(\App\Modules\FishSales\Support\FishSaleSettings::COSTS) as $part)<x-form.number :name="'costs['.$part.']'" :label="__('fish_sales.costs.'.$part)" />@endforeach
    <x-form.select name="cost_account_id" :label="__('fish_sales.fields.cost_account_id')" :options="$payments" :value="$payment" />
</div>
