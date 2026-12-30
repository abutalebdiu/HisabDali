{{--
    M03.06 Dependent drop-downs: district → upazila → union (or ward), from the
    location tables. Added by hand. The lists for the chosen district and
    upazila are drawn on the server, so the form works without JavaScript once
    they are chosen; with JavaScript each change fetches the next list from the
    JSON API ($apiRoute, for example "panel.locations.api_children").
    With $villagesBox the villages of the chosen union are listed under it
    ("এটা কি আপনার গ্রাম?", M03.07).

    @include('locations::partials.picker', [
        'apiRoute' => 'panel.locations.api_children',
        'district' => $districtModel, 'upazila' => $upazilaModel, 'union' => $unionModel,
        'unionField' => 'union_id', 'villagesBox' => true,
    ])
--}}
@php
    use App\Models\District;
    use App\Models\Union;
    use App\Models\Upazila;

    $unionField = $unionField ?? 'union_id';
    $districtId = (string) old('picker_district', $district?->getKey());
    $upazilaId = (string) old('picker_upazila', $upazila?->getKey());
    $unionId = (string) old($unionField, $union?->getKey());
    $urls = [
        'upazila' => route($apiRoute, 'upazila'),
        'union' => route($apiRoute, 'union'),
        'village' => route($apiRoute, 'village'),
    ];
    $boxId = 'picker_'.str_replace(['.', '[', ']'], '_', $unionField);
    $districtOptions = District::query()->active()->ordered()->get()->mapWithKeys(fn ($d) => [$d->getKey() => $d->label()])->all();
@endphp

<div class="grid gap-4 sm:grid-cols-3 sm:col-span-2" id="{{ $boxId }}" data-location-picker>
    <x-form.select name="picker_district" :label="__('locations.picker.district')" :value="$districtId" :options="$districtOptions" required data-picker-level="district" />
    <x-form.select name="picker_upazila" :label="__('locations.picker.upazila')" :value="$upazilaId" :options="$districtId !== '' ? Upazila::groupedOptions($districtId) : []" required data-picker-level="upazila" />
    <x-form.select :name="$unionField" :label="__('locations.picker.union')" :value="$unionId" :options="$upazilaId !== '' ? Union::groupedOptions($upazilaId) : []" required data-picker-level="union" />

    @if (! empty($villagesBox))
        <div class="sm:col-span-3 rounded-lg bg-sky-50 px-4 py-3 text-sm text-sky-900" data-picker-villages hidden>
            <p class="font-medium">{{ __('locations.picker.similar_title') }}</p>
            <p class="text-xs text-sky-800 mb-2">{{ __('locations.picker.similar_help') }}</p>
            <ul class="flex flex-wrap gap-1" data-picker-village-list></ul>
        </div>
    @endif
</div>
<script>
    (() => {
        const box = document.getElementById(@js($boxId));
        if (!box) return;
        const urls = @js($urls);
        const text = { pick: @js(__('ui.select_one')), first: @js(__('locations.picker.pick_first')), loading: @js(__('locations.picker.loading')), none: @js(__('locations.picker.none_here')) };
        const sel = (level) => box.querySelector('[data-picker-level="' + level + '"]');
        const district = sel('district'), upazila = sel('upazila'), union = sel('union');
        const villages = box.querySelector('[data-picker-villages]');
        const reset = (select, label) => { select.replaceChildren(new Option(label, '')); select.disabled = label !== text.pick; };
        const load = async (level, parentId, select) => {
            reset(select, text.loading);
            try {
                const res = await fetch(urls[level] + '?parent=' + encodeURIComponent(parentId), { headers: { Accept: 'application/json' } });
                const rows = res.ok ? (await res.json()).data : [];
                reset(select, rows.length ? text.pick : text.none);
                const kinds = [...new Set(rows.map((row) => row.type_label))];
                kinds.forEach((kind) => {
                    const group = document.createElement('optgroup');
                    group.label = kind;
                    rows.filter((row) => row.type_label === kind).forEach((row) => (kinds.length > 1 ? group : select).append(new Option(row.label, row.id)));
                    if (kinds.length > 1) select.append(group);
                });
                return rows;
            } catch (e) { reset(select, text.none); return []; }
        };
        const showVillages = async () => {
            if (!villages) return;
            villages.hidden = true;
            if (!union.value) return;
            const res = await fetch(urls.village + '?parent=' + encodeURIComponent(union.value), { headers: { Accept: 'application/json' } });
            const rows = res.ok ? (await res.json()).data : [];
            const list = villages.querySelector('[data-picker-village-list]');
            list.replaceChildren(...rows.map((row) => { const li = document.createElement('li'); li.className = 'rounded-full bg-white px-2 py-0.5 ring-1 ring-sky-200'; li.textContent = row.label; return li; }));
            villages.hidden = rows.length === 0;
        };
        district.addEventListener('change', async () => {
            reset(union, text.first);
            if (!district.value) { reset(upazila, text.first); return; }
            await load('upazila', district.value, upazila);
            showVillages();
        });
        upazila.addEventListener('change', async () => {
            if (!upazila.value) { reset(union, text.first); return; }
            await load('union', upazila.value, union);
            showVillages();
        });
        union.addEventListener('change', showVillages);
        if (!district.value) reset(upazila, text.first);
        if (!upazila.value) reset(union, text.first);
        showVillages();
    })();
</script>
