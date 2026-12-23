{{-- M37.05 Rows of parts. Needs $part (bought or stock), $from, $until, $items, $stores. Added by hand (batch 24). --}}
@for ($i = $from; $i < $until; $i++)
    @if ($part === 'bought')
        <div class="grid grid-cols-6 gap-2 border-t border-gray-100 pt-3 first:border-0 first:pt-0">
            <div class="col-span-6 sm:col-span-3"><x-form.text :name="'bought['.$i.'][name]'" :label="__('vehicle_costs.fields.bought_name')" maxlength="120" list="usual-parts" autocomplete="off" /></div>
            <div class="col-span-2 sm:col-span-1"><x-form.number :name="'bought['.$i.'][qty]'" :label="__('vehicle_costs.fields.bought_qty')" :decimals="3" /></div>
            <div class="col-span-4 sm:col-span-2"><x-form.number :name="'bought['.$i.'][amount]'" :label="__('vehicle_costs.fields.bought_amount')" /></div>
        </div>
    @else
        <div class="grid grid-cols-6 gap-2 border-t border-gray-100 pt-3 first:border-0 first:pt-0">
            <div class="col-span-6 sm:col-span-3"><x-form.select :name="'stock['.$i.'][item_id]'" :label="__('vehicle_costs.fields.stock_item_id')" :options="$items" /></div>
            <div @class(['sm:col-span-1', 'col-span-2' => count($stores) > 1, 'col-span-6' => count($stores) < 2])><x-form.number :name="'stock['.$i.'][qty]'" :label="__('vehicle_costs.fields.stock_qty')" :decimals="3" /></div>
            @if (count($stores) > 1)<div class="col-span-4 sm:col-span-2"><x-form.select :name="'stock['.$i.'][stock_location_id]'" :label="__('vehicle_costs.fields.stock_stock_location_id')" :options="$stores" :value="array_key_first($stores)" /></div>
            @else<input type="hidden" name="stock[{{ $i }}][stock_location_id]" value="{{ array_key_first($stores) }}">@endif
        </div>
    @endif
@endfor
