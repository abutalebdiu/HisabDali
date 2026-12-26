{{--
    M57.03, M58.04 What it cost: nothing, out of the store, or bought now. All
    fields are there, so it works without javascript. Needs $sources, $items,
    $stores, $payments, $payment, $parties; $units (keys of livestock.units),
    $values (starting values), $ask (words over it), $qtyFirst (the amount is
    asked above already). Added by hand (batch 35).
--}}
@php
    $values ??= []; $ask ??= null; $unitWords = collect((array) __('livestock.units'))->only($units)->all(); $now = old('source', $values['source'] ?? 'none');
@endphp
<fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ $ask ?? __('care_plans.cost.title') }}</legend>
    <div class="clear-both flex flex-wrap gap-2 text-sm">@foreach ($sources as $source)@continue($source === 'stock' && $items === [] && $now !== 'stock')<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="source" value="{{ $source }}" class="h-5 w-5" @checked($now === $source)> {{ $source === 'none' && $ask === null ? __('care_plans.cost.none') : __('livestock.sources.'.$source) }}</label>@endforeach</div>
    @error('source')<p class="error">{{ $message }}</p>@enderror
    @if (empty($qtyFirst))<div class="grid grid-cols-2 gap-4"><x-form.number name="qty" :label="__('livestock.fields.qty')" :decimals="3" :value="$values['qty'] ?? null" /><x-form.select name="unit" :label="__('livestock.fields.unit')" :options="$unitWords" :value="$values['unit'] ?? array_key_first($unitWords)" /></div>@endif
    @if ($items !== [])
        <details @if ($now === 'stock') open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('livestock.sources.stock') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2"><x-form.select name="item_id" :label="__('livestock.fields.item_id')" :options="$items" :value="$values['item_id'] ?? null" />@if (count($stores) > 1)<x-form.select name="stock_location_id" :label="__('livestock.fields.stock_location_id')" :options="$stores" :value="$values['stock_location_id'] ?? array_key_first($stores)" />@else<input type="hidden" name="stock_location_id" value="{{ array_key_first($stores) }}">@error('stock_location_id')<p class="error">{{ $message }}</p>@enderror @endif</div></details>
    @elseif (in_array('stock', $sources, true))
        @error('item_id')<p class="error">{{ $message }}</p>@enderror
    @endif
    @if (in_array('bought', $sources, true))
        <details @if ($now === 'bought') open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('livestock.sources.bought') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <x-form.number name="cost" :label="__('livestock.fields.cost')" :value="$values['cost'] ?? null" />
                <x-form.select name="pay" :label="__('livestock.fields.pay')" :options="(array) __('livestock.pays')" :value="$values['pay'] ?? 'now'" />
                <x-form.select name="payment_account_id" :label="__('livestock.fields.payment_account_id')" :options="$payments" :value="$values['payment_account_id'] ?? $payment" />
                <x-form.select name="party_id" :label="__('livestock.fields.party_id')" :options="$parties" :value="$values['party_id'] ?? null" />
            </div></details>
    @endif
    @if ($items !== [] && count($sources) > 1)<p class="help">{{ __('care_plans.cost.once') }}</p>@endif
</fieldset>
