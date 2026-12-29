{{-- M71.02 Rows of goods with a quantity in their own unit; for wood the measures may be typed instead. Needs $field, $options (id => name), $rows (how many), $have (list of item_id, qty), $sizes (measures offered: girth, width, thick; [] for none); $taka: also a worth. Added by hand (batch 42). --}}
@php $n = min((int) \App\Modules\FurnitureGoods\Support\FurnitureSettings::get('make_max'), max($rows, count($have) + 1, count(is_array(old($field)) ? old($field) : []) + 1)); $taka ??= false; @endphp
<div class="space-y-3">
    @error($field)<p class="error">{{ $message }}</p>@enderror
    @for ($i = 0; $i < $n; $i++)
        @php $line = $have[$i] ?? null; $m = $field.'.'.$i.'.m'; $open = $errors->has($m.'.*') || array_filter(is_array(old($m)) ? old($m) : []) !== []; @endphp
        <div class="border-b border-gray-100 pb-3" data-wood-row>
            <div @class(['grid grid-cols-3 gap-2', 'sm:grid-cols-4' => $taka])>
                <div class="col-span-2"><x-form.select :name="$field.'['.$i.'][item_id]'" :label="$i === 0 ? __('furniture_makes.fields.row_item') : null" :options="$options" :value="$line['item_id'] ?? null" :aria-label="__('furniture_makes.fields.row_item')" /></div>
                <x-form.number :name="$field.'['.$i.'][qty]'" :label="$i === 0 ? __('furniture_makes.fields.row_qty') : null" :decimals="3" :value="$line['qty'] ?? null" :aria-label="__('furniture_makes.fields.row_qty')" />
                @if ($taka)<div class="col-span-3 sm:col-span-1"><x-form.number :name="$field.'['.$i.'][taka]'" :label="$i === 0 ? __('furniture_makes.fields.row_taka') : null" :decimals="2" :placeholder="__('furniture_makes.fields.row_taka')" :aria-label="__('furniture_makes.fields.row_taka')" /></div>@endif
            </div>
            @if ($sizes !== [])
                <details class="mt-1 text-sm" @if ($open) open @endif><summary class="cursor-pointer text-emerald-700">{{ __('furniture_makes.by_measure') }}</summary>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-5">@foreach (['length', ...$sizes, 'pieces'] as $box)<x-form.text :name="$field.'['.$i.'][m]['.$box.']'" :label="__('furniture_goods.measure.'.$box)" maxlength="30" autocomplete="off" :data-m="$box" />@endforeach</div>
                    <p class="mt-1">{{ __('furniture_goods.measure.cft') }}: <span class="font-semibold" data-wood-cft></span> <span class="text-gray-600">{{ __('furniture_makes.by_measure_help') }}</span></p></details>
            @endif
        </div>
    @endfor
</div>
@if ($sizes !== [])@include('furniture_goods::partials.reckon')@endif
