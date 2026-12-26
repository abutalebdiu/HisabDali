{{-- M59.01 One animal on the buying form. Needs $i, $kinds. Added by hand (batch 36). --}}
@php use App\Modules\FatCattle\Support\FatCattle; $k = "rows[$i]"; $e = 'rows.'.$i.'.'; $small = in_array(old($e.'kind'), ['goat', 'sheep'], true); @endphp
<fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ __('fat_buys.animal', ['n' => \App\Support\Display::number($i + 1)]) }}</legend>
    <div class="clear-both grid gap-3 sm:grid-cols-2">
        <x-form.number :name="$k.'[price]'" :label="__('fat_buys.fields.price')" :required="$i === 0" inputmode="decimal" />
        <x-form.text :name="$k.'[name]'" :label="__('fat_buys.fields.name')" maxlength="100" />
    </div>
    <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="label" for="kind-{{ $i }}">{{ __('fat_cattle.fields.kind') }}</label><select id="kind-{{ $i }}" name="{{ $k }}[kind]" class="input">@foreach ($kinds as $v => $word)<option value="{{ $v }}" @selected(old($e.'kind', array_key_first($kinds)) === $v)>{{ $word }}</option>@endforeach</select>@error($e.'kind')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label class="label" for="sort-{{ $i }}">{{ __('fat_cattle.fields.sort') }}</label><select id="sort-{{ $i }}" name="{{ $k }}[sort]" class="input">@foreach (FatCattle::SORTS as $s)<option value="{{ $s }}" @selected(old($e.'sort', 'bull') === $s)>{{ __('fat_cattle.sorts.any.'.$s) }}</option>@endforeach</select>@error($e.'sort')<p class="error">{{ $message }}</p>@enderror</div>
    </div>
    @include('fat_cattle::partials.weigh_fields', ['at' => $k, 'label' => __('fat_buys.fields.kg'), 'values' => []])
    <details @if ($errors->hasAny([$e.'tag', $e.'colour', $e.'teeth', $e.'breed', $e.'age_months'])) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('fat_buys.more') }}</summary>
        <div class="mt-2 grid gap-3 sm:grid-cols-2">
            <x-form.text :name="$k.'[tag]'" :label="__('fat_cattle.fields.tag')" maxlength="40" /><x-form.text :name="$k.'[colour]'" :label="__('fat_cattle.fields.colour')" maxlength="60" />
            <x-form.text :name="$k.'[teeth]'" :label="__('fat_cattle.fields.teeth')" maxlength="80" /><x-form.number :name="$k.'[age_months]'" :label="__('fat_buys.fields.age_months')" :decimals="0" /><x-form.text :name="$k.'[breed]'" :label="__('fat_cattle.fields.breed')" maxlength="80" />
        </div></details>
</fieldset>
