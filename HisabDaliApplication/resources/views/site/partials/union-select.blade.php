{{--
    The union under an upazila, not a must (M16.02, batch 50), after site.partials.upazila-select. It shows only when the
    upazila has unions on the list. With javascript the list follows the upazila chosen in #{{ $upazilaId }}; without it
    the list of a new upazila comes when the form is saved. Needs $id, $name, $label, $districtId, $upazilaId, $district,
    $upazila, $selected; $class and $help may be given. Added by hand.
--}}
@php
    use App\Support\Site\Unions;
    $district = is_string($district ?? null) ? $district : null;
    $upazila = is_string($upazila ?? null) ? $upazila : null;
    $selected = Unions::current($district, $upazila, is_string($selected ?? null) ? $selected : null);
    $unionNames = Unions::names($district, $upazila);
@endphp
<div id="{{ $id }}_box" @if ($unionNames === []) hidden @endif>
    <label for="{{ $id }}" class="label">{{ $label }}</label>
    <select id="{{ $id }}" name="{{ $name }}" class="{{ $class ?? 'input' }}">
        <option value="">{{ __('storefront.union.none') }}</option>
        @foreach ($unionNames as $unionName)<option value="{{ $unionName }}" @selected($selected === $unionName)>{{ Unions::label($district, $upazila, $unionName) }}</option>@endforeach
    </select>
    @if (! empty($help))<p class="help">{{ $help }}</p>@endif
    <noscript><p class="help">{{ __('storefront.union.after_save') }}</p></noscript>
    @error($name)<p class="error">{{ $message }}</p>@enderror
</div>
<script>
    (() => {
        const box = document.getElementById(@js($id.'_box')), select = document.getElementById(@js($id));
        const district = document.getElementById(@js($districtId)), upazila = document.getElementById(@js($upazilaId));
        if (!box || !district || !upazila) return;
        let asked = 0;
        const fill = async () => {
            const mine = ++asked;
            select.replaceChildren(select.options[0]);
            select.value = '';
            box.hidden = true;
            if (!district.value || !upazila.value) return;
            try {
                const res = await fetch(@js(route('shop.unions')) + '?' + new URLSearchParams({ district: district.value, upazila: upazila.value }), { headers: { Accept: 'application/json' } });
                const rows = res.ok ? (await res.json()).data : [];
                if (mine !== asked) return;
                rows.forEach((row) => select.append(new Option(row.label, row.id)));
                box.hidden = rows.length === 0;
            } catch (e) { /* the list comes with the next page */ }
        };
        district.addEventListener('change', fill);
        upazila.addEventListener('change', fill);
    })();
</script>
