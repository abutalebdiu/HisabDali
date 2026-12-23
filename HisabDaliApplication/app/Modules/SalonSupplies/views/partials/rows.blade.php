{{-- M42.05 Rows of item, quantity and unit; the units that do not fit the item are hidden where javascript runs. Needs $rows (how many), $items, $units (item => unit => name), $have (saved lines). Added by hand (batch 26). --}}
@php $all = collect($units)->reduce(fn ($c, $u) => $c + $u, []); $qtyOf = fn ($q) => $q === null ? null : rtrim(rtrim((string) $q, '0'), '.'); @endphp
<div class="space-y-3" data-supply-rows>
    @for ($i = 0; $i < $rows; $i++)
        @php $line = $have[$i] ?? null; @endphp
        <div class="grid grid-cols-2 gap-2 border-b border-gray-100 pb-3 sm:grid-cols-4" data-supply-row>
            <div class="col-span-2"><x-form.select :name="'rows['.$i.'][item_id]'" :label="$i === 0 ? __('salon_supplies.fields.item') : null" :options="$items" :value="$line?->item_id" :aria-label="__('salon_supplies.fields.item')" /></div>
            <x-form.number :name="'rows['.$i.'][qty]'" :label="$i === 0 ? __('salon_supplies.fields.qty') : null" :decimals="3" :value="$qtyOf($line?->qty)" :aria-label="__('salon_supplies.fields.qty')" />
            <x-form.select :name="'rows['.$i.'][unit_id]'" :label="$i === 0 ? __('salon_supplies.fields.unit') : null" :options="$all" :value="$line?->unit_id" :aria-label="__('salon_supplies.fields.unit')" />
        </div>
    @endfor
</div>
<script>
    (() => { const units = {{ \Illuminate\Support\Js::from($units) }};
        document.querySelectorAll('[data-supply-row]').forEach((row) => { const [item, unit] = row.querySelectorAll('select');
            const fit = () => { const mine = units[item.value] || {}; const ids = Object.keys(mine); [...unit.options].forEach((o) => { o.hidden = o.disabled = o.value !== '' && ids.length > 0 && ! ids.includes(o.value); }); if (unit.selectedOptions[0]?.disabled) unit.value = ''; if (unit.value === '' && ids.length === 1) unit.value = ids[0]; };
            item.addEventListener('change', fit); fit(); }); })();
</script>
