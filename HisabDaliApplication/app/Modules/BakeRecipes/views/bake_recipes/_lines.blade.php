{{-- M67.01, M67.02 Rows of material, quantity and unit; units that do not fit are hidden where javascript runs. Needs $field, $rows (how many), $materials (id => name), $units (id => unit => name), $have (list of item_id, qty, unit_id). Added by hand (batch 40). --}}
@php $all = collect($units)->reduce(fn ($c, $u) => $c + $u, []); $plain = fn ($q) => $q === null || $q === '' ? null : (str_contains((string) $q, '.') ? rtrim(rtrim((string) $q, '0'), '.') : (string) $q); @endphp
<div class="space-y-3">
    @for ($i = 0; $i < $rows; $i++)
        @php $line = $have[$i] ?? null; @endphp
        <div class="grid grid-cols-2 gap-2 border-b border-gray-100 pb-3 sm:grid-cols-4" data-bake-row>
            <div class="col-span-2"><x-form.select :name="$field.'['.$i.'][item_id]'" :label="$i === 0 ? __('bake_recipes.fields.line_item') : null" :options="$materials" :value="$line['item_id'] ?? null" :aria-label="__('bake_recipes.fields.line_item')" /></div>
            <x-form.number :name="$field.'['.$i.'][qty]'" :label="$i === 0 ? __('bake_recipes.fields.line_qty') : null" :decimals="3" :value="$plain($line['qty'] ?? null)" :aria-label="__('bake_recipes.fields.line_qty')" />
            <x-form.select :name="$field.'['.$i.'][unit_id]'" :label="$i === 0 ? __('bake_recipes.fields.line_unit') : null" :options="$all" :value="$line['unit_id'] ?? null" :aria-label="__('bake_recipes.fields.line_unit')" />
        </div>
    @endfor
</div>
@once
<script>
    document.addEventListener('DOMContentLoaded', () => { const units = {{ \Illuminate\Support\Js::from($units) }};
        document.querySelectorAll('[data-bake-row]').forEach((row) => { const [item, unit] = row.querySelectorAll('select');
            const fit = () => { const mine = units[item.value] || {}; const ids = Object.keys(mine); [...unit.options].forEach((o) => { o.hidden = o.disabled = o.value !== '' && ids.length > 0 && ! ids.includes(o.value); }); if (unit.selectedOptions[0]?.disabled) unit.value = ''; if (unit.value === '' && ids.length === 1) unit.value = ids[0]; };
            item.addEventListener('change', fit); fit(); }); });
</script>
@endonce
