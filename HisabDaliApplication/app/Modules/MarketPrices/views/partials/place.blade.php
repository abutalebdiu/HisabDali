{{--
    M29.01 District, then upazila (field upazila_id). The upazilas of the chosen district are drawn on the server; with javascript they are fetched when the
    district changes, without it the form comes back with them after a send. Needs $district and $upazila (ids or null). Added by hand (batch 25).
--}}
@php
    $districtId = (string) old('place_district', $district ?? '');
    $places = \App\Models\District::query()->active()->ordered()->get()->mapWithKeys(fn ($d) => [$d->getKey() => $d->label()])->all();
    $districtId = isset($places[$districtId]) ? $districtId : '';
@endphp
<x-form.select name="place_district" :label="__('market_prices.fields.district')" :value="$districtId" :options="$places" required />
<x-form.select name="upazila_id" :label="__('price_markets.fields.upazila_id')" :value="$upazila ?? ''" :options="$districtId === '' ? [] : \App\Models\Upazila::options($districtId)" :help="$districtId === '' ? __('market_prices.place_help') : null" required />
<script>
    (() => {
        const from = document.getElementById('place_district'), to = document.getElementById('upazila_id');
        if (!from || !to) return;
        const first = to.options[0].text;
        from.addEventListener('change', async () => {
            to.replaceChildren(new Option(first, ''));
            if (!from.value) return;
            try {
                const res = await fetch(@js(route('locations.api_children', 'upazila')) + '?parent=' + encodeURIComponent(from.value), { headers: { Accept: 'application/json' } });
                (res.ok ? (await res.json()).data : []).forEach((row) => to.append(new Option(row.label, row.id)));
            } catch (e) {}
        });
    })();
</script>
