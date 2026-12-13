@php
    use App\Support\Display;
    use App\Support\Site\Locations;
    use App\Support\Site\SampleCatalog as C;
    use App\Support\Site\Upazilas;
    // The saved address that matches what is in the fields now, else "Another address".
    $match = 'other';
    foreach ($addresses as $i => $a) {
        if ($a['district'] === ($current['district'] ?? null) && $a['upazila'] === ($current['upazila'] ?? null)) { $match = $i; break; }
    }
@endphp
{{--
    Saved addresses (M03.10, M17): pick one and the district, upazila and
    address fields below fill in; "Another address" leaves them for typing.
    The fields stay editable. Without JavaScript the default address is
    already in the fields.
--}}
<fieldset class="mt-4" data-saved-addresses data-district="{{ $districtId }}" data-upazila="{{ $upazilaId }}" data-line="{{ $lineId }}">
    <legend class="label">{{ __('location.saved_title') }}</legend>
    <div class="grid gap-2 sm:grid-cols-2">
        @foreach ($addresses as $i => $a)
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-3 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                <input type="radio" name="saved_address" value="{{ $i }}" @checked($match === $i) class="mt-1 h-4 w-4 shrink-0 accent-emerald-600" data-district-value="{{ $a['district'] }}" data-upazila-value="{{ $a['upazila'] }}" data-line-value="{{ $a['line'] }}">
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold text-gray-900">{{ C::t($a['label']) }}</span>
                    <span class="block text-gray-600">{{ Display::digits($a['line']) }}, {{ Upazilas::label($a['district'], $a['upazila']) }}, {{ C::t(Locations::district($a['district'])) }}</span>
                </span>
            </label>
        @endforeach
        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-dashed border-gray-300 p-3 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
            <input type="radio" name="saved_address" value="other" @checked($match === 'other') class="mt-1 h-4 w-4 shrink-0 accent-emerald-600">
            <span class="min-w-0 flex-1"><span class="block font-semibold text-gray-900">+ {{ __('location.other') }}</span><span class="block text-gray-600">{{ __('location.other_help') }}</span></span>
        </label>
    </div>
</fieldset>
<script>
    (() => {
        const box = document.currentScript.previousElementSibling;
        const get = (key) => document.getElementById(box.dataset[key]);
        box.querySelectorAll('input[name="saved_address"]').forEach((radio) => radio.addEventListener('change', () => {
            const district = get('district'), upazila = get('upazila'), line = get('line');
            if (radio.value === 'other') {
                if (line) { line.value = ''; line.focus(); }
                return;
            }
            if (district) { district.value = radio.dataset.districtValue; district.dispatchEvent(new Event('change')); }
            if (upazila) upazila.value = radio.dataset.upazilaValue;
            if (line) line.value = radio.dataset.lineValue;
        }));
    })();
</script>
