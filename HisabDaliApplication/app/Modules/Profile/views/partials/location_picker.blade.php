{{--
    M01.03 Area picker for the profile (FR-M01.03-02): district → upazila → union → village,
    every level optional, the lowest one chosen is kept. Added by hand, after
    locations::partials.picker (M03.06): the lists for the chosen levels are drawn on the server,
    so the form works without JavaScript; with JavaScript each change fetches the next list from
    the public location API (locations.api_children). Active places only.

    @include('profile::partials.location_picker', ['chain' => ['district' => id, 'upazila' => id, ...]])
--}}
@php
    use App\Models\District;
    use App\Models\Union;
    use App\Models\Upazila;
    use App\Models\Village;
    use App\Modules\Profile\Support\ProfileLocation;

    $levels = ProfileLocation::levels();
    $value = fn (string $level) => (string) old(ProfileLocation::field($level), $chain[$level] ?? '');
    $lists = [
        'district' => District::query()->active()->ordered()->get()->mapWithKeys(fn ($d) => [$d->getKey() => $d->label()])->all(),
        'upazila' => $value('district') !== '' ? Upazila::options($value('district')) : [],
        'union' => $value('upazila') !== '' ? Union::options($value('upazila')) : [],
        'village' => $value('union') !== '' ? Village::options($value('union')) : [],
    ];
    $urls = [];
    foreach ($levels as $level) {
        $urls[$level] = Route::has('locations.api_children') ? route('locations.api_children', $level) : null;
    }
@endphp

<div class="grid gap-4 sm:grid-cols-2" id="profile_area_picker">
    @foreach ($levels as $level)
        <x-form.select :name="ProfileLocation::field($level)" :label="__('locations.levels.'.$level)" :value="$value($level)" :options="$lists[$level] ?? []" data-area-level="{{ $level }}" />
    @endforeach
</div>
<script>
    (() => {
        const box = document.getElementById('profile_area_picker');
        if (!box) return;
        const urls = @js($urls);
        const order = @js($levels);
        const text = { pick: @js(__('ui.select_one')), loading: @js(__('locations.picker.loading')), none: @js(__('locations.picker.none_here')) };
        const sel = (level) => box.querySelector('[data-area-level="' + level + '"]');
        const reset = (select, label) => { select.replaceChildren(new Option(label, '')); };
        order.forEach((level, i) => {
            const select = sel(level);
            select.addEventListener('change', async () => {
                order.slice(i + 1).forEach((lower) => reset(sel(lower), text.pick));
                const next = order[i + 1];
                if (!next || !select.value || !urls[next]) return;
                const target = sel(next);
                reset(target, text.loading);
                try {
                    const res = await fetch(urls[next] + '?parent=' + encodeURIComponent(select.value), { headers: { Accept: 'application/json' } });
                    const rows = res.ok ? (await res.json()).data : [];
                    reset(target, rows.length ? text.pick : text.none);
                    rows.forEach((row) => target.append(new Option(row.label, row.id)));
                } catch (e) { reset(target, text.none); }
            });
        });
    })();
</script>
