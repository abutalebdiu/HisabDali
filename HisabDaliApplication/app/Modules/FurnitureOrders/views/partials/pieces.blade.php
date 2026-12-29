{{-- M71.01 What to make: one box for each kind of furniture, the first open. Works without a script: "more" brings empty boxes. Needs $there (rows as they stand), $shown (how many boxes), $rows, $see (prices). Added by hand (batch 42). --}}
@php use App\Support\Display; $typed = is_array(old('pieces')) ? old('pieces') : null; @endphp
<input type="hidden" name="rows" value="{{ $rows }}">
@if ($see)<p class="help">{{ __('furniture_orders.form.price_help') }}</p>@endif
@for ($i = 0; $i < $shown; $i++)
    @php $p = $there[$i] ?? []; $box = 'pieces['.$i.']'; $full = $p !== [] || array_filter(array_diff_key(is_array($typed[$i] ?? null) ? $typed[$i] : [], ['unit' => 1, 'qty' => 1]), filled(...)) !== []; @endphp
    <details class="mt-3 rounded-lg border border-gray-200 px-3 py-2" @if ($i === 0 || $full || $errors->has('pieces.'.$i.'.*')) open @endif><summary class="cursor-pointer font-medium text-emerald-800">{{ __('furniture_orders.form.piece', ['n' => Display::number($i + 1)]) }}@if (filled($p['what'] ?? null)): {{ $p['what'] }}@endif</summary>
        @if (isset($p['id']))<input type="hidden" name="{{ $box }}[id]" value="{{ $p['id'] }}">@endif
        <div class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-[2fr_1fr_1fr]"><div class="col-span-2 sm:col-span-1"><x-form.text :name="$box.'[what]'" :label="__('furniture_orders.fields.what')" :value="$p['what'] ?? null" maxlength="80" /></div><x-form.number :name="$box.'[qty]'" :label="__('furniture_orders.fields.qty')" :value="$p['qty'] ?? 1" :decimals="0" />@if ($see)<x-form.number :name="$box.'[price]'" :label="__('furniture_orders.fields.price')" :value="$p['price'] ?? null" />@else @error('pieces.'.$i.'.price')<p class="error">{{ $message }}</p>@enderror @endif</div>
        <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">@foreach (['length', 'width', 'height'] as $side)<x-form.text :name="$box.'['.$side.']'" :label="__('furniture_orders.fields.'.$side)" :value="isset($p[$side]) ? Display::digits((string) $p[$side]) : null" maxlength="24" autocomplete="off" />@endforeach<x-form.select :name="$box.'[unit]'" :label="__('furniture_orders.fields.unit')" :options="__('furniture_orders.units')" :value="$p['unit'] ?? 'inch'" /></div>
        <p class="help">{{ __('furniture_orders.form.size_help') }}</p>
        <div class="mt-3 grid gap-3 sm:grid-cols-2"><x-form.text :name="$box.'[wood]'" :label="__('furniture_orders.fields.wood')" :value="$p['wood'] ?? null" maxlength="80" /><x-form.text :name="$box.'[finish]'" :label="__('furniture_orders.fields.finish')" :value="$p['finish'] ?? null" maxlength="80" /></div>
        <div class="mt-3"><x-form.text :name="$box.'[design]'" :label="__('furniture_orders.fields.design')" :value="$p['design'] ?? null" maxlength="300" /></div>
        @if (isset($p['id']))<div class="mt-2"><x-form.checkbox :name="$box.'[gone]'" :label="__('furniture_orders.fields.gone')" /></div>@endif
    </details>
@endfor
<button type="submit" name="more" value="1" class="btn-link mt-2 !px-0" formnovalidate>{{ __('furniture_orders.form.more') }}</button>
