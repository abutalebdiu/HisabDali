{{--
    M33.01 Where an asset is: district → upazila → union → village, all
    optional (a plot or a pump may have no fixed place). Each list fills the
    next one from panel.locations.api_children (M03.06); without script the
    lists come from the server for the saved values.
    Params: $asset (Asset). Added by hand.
--}}
@php
    use App\Models\District;
    use App\Models\Upazila;
    use App\Models\Union;
    use App\Models\Village;
    $sel = [
        'district' => old('district_id', $asset->district_id),
        'upazila' => old('upazila_id', $asset->upazila_id),
        'union' => old('union_id', $asset->union_id),
        'village' => old('village_id', $asset->village_id),
    ];
    $lists = [
        'district' => District::options(),
        'upazila' => $sel['district'] ? Upazila::options($sel['district']) : [],
        'union' => $sel['upazila'] ? Union::options($sel['upazila']) : [],
        'village' => $sel['union'] ? Village::options($sel['union']) : [],
    ];
    $order = ['district', 'upazila', 'union', 'village'];
@endphp

<div class="grid gap-4 sm:grid-cols-2" data-place-picker data-url="{{ route('panel.locations.api_children', ['level' => '__level__']) }}">
    @foreach ($order as $i => $level)
        <div>
            <label for="{{ $level }}_id" class="label">{{ __('assets.fields.'.$level.'_id') }}</label>
            <select id="{{ $level }}_id" name="{{ $level }}_id" data-level="{{ $level }}" data-next="{{ $order[$i + 1] ?? '' }}" @class(['input', 'input-error' => $errors->has($level.'_id')])>
                <option value="">{{ __('ui.select_one') }}</option>
                @foreach ($lists[$level] as $id => $label)
                    <option value="{{ $id }}" @selected((string) $sel[$level] === (string) $id)>{{ $label }}</option>
                @endforeach
            </select>
            @error($level.'_id')<p class="error">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>

@once
    <script>
        document.querySelectorAll('[data-place-picker]').forEach(function (box) {
            var url = box.dataset.url;
            box.querySelectorAll('select[data-level]').forEach(function (select) {
                select.addEventListener('change', function () {
                    var next = select.dataset.next, el = select;
                    // Clear every list below this one.
                    while (el && el.dataset.next) {
                        el = box.querySelector('select[data-level="' + el.dataset.next + '"]');
                        if (el) { el.length = 1; }
                    }
                    if (!next || !select.value) { return; }
                    fetch(url.replace('__level__', next) + '?parent=' + encodeURIComponent(select.value), {headers: {'Accept': 'application/json'}})
                        .then(function (r) { return r.ok ? r.json() : {data: []}; })
                        .then(function (json) {
                            var target = box.querySelector('select[data-level="' + next + '"]');
                            (json.data || []).forEach(function (row) { target.add(new Option(row.label, row.id)); });
                        });
                });
            });
        });
    </script>
@endonce
