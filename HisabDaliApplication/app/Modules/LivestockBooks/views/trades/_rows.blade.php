{{-- M30.02 Rows of the form: heads and weight, or a quantity, and the price. Needs $from, $until, $kind, $what, $heads, $fish, $unit, $kinds. Added by hand (batch 25). --}}
@php
    use App\Modules\LivestockBooks\Support\LivestockBooksSettings; use App\Modules\LivestockBooks\Models\LivestockTrade;
    $priced = $kind !== LivestockTrade::GIVE; $told = $heads ? null : LivestockBooksSettings::get('produce')[$what] ?? null;
    $units = collect(LivestockBooksSettings::get('units'))->mapWithKeys(fn ($u) => [$u => __('livestock_books.units.'.$u)])->all();
    $names = $kinds->mapWithKeys(fn ($k) => [(string) $k->getKey() => $k->name])->all();
@endphp
@for ($i = $from; $i < $until; $i++)
    <div class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 first:border-0 first:pt-0 sm:grid-cols-4">
        @if ($fish && $names !== [])<div class="col-span-2"><x-form.select :name="'lines['.$i.'][kind_id]'" :label="__('livestock_books.fields.kind_id')" :options="$names" :value="count($names) > $i ? array_keys($names)[$i] : null" /></div>@endif
        @if ($fish && $kind === LivestockTrade::BUY)<div class="col-span-2"><x-form.text :name="'lines['.$i.'][kind_name]'" :label="__('livestock_books.fields.kind_name')" maxlength="60" autocomplete="off" /></div>@endif
        @if ($what === 'other')<div class="col-span-2"><x-form.text :name="'lines['.$i.'][name]'" :label="__('livestock_books.fields.name')" maxlength="80" required /></div>@endif
        @if ($heads && ! $fish && ! $unit->isAnimal())<x-form.number :name="'lines['.$i.'][heads]'" :label="__('livestock_books.fields.heads')" :decimals="0" required />@endif
        <x-form.number :name="'lines['.$i.'][qty]'" :label="$heads ? __('livestock_books.fields.'.($fish ? 'weight' : 'weight_optional')) : __('livestock_books.fields.qty').($told ? ' ('.__('livestock_books.units.'.$told).')' : '')" :decimals="3" />
        @if ($fish)<x-form.number :name="'lines['.$i.'][heads]'" :label="__('livestock_books.fields.heads_optional')" :decimals="0" />@endif
        @if ($what === 'other')<x-form.select :name="'lines['.$i.'][unit]'" :label="__('livestock_books.fields.unit')" :options="$units" required />@endif
        @if ($priced)
            <x-form.number :name="'lines['.$i.'][rate]'" :label="__('livestock_books.fields.rate')" />
            <x-form.number :name="'lines['.$i.'][amount]'" :label="__('livestock_books.fields.'.($kind === LivestockTrade::HOME ? 'amount_home' : 'amount'))" />
        @endif
    </div>
@endfor
