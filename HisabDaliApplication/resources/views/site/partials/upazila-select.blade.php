@php
    use App\Support\Site\Locations;
    use App\Support\Site\Upazilas;
    $name = $name ?? 'upazila';
    $selected = (string) ($selected ?? '');
    $en = app()->getLocale() === 'en';
@endphp
{{--
    Upazila or city corporation picked from the district's list (M03.02, M03.10).
    Without JavaScript every district's list shows, grouped; with it only the
    list of the district chosen in #{{ $districtId }} shows. The Bangla name is
    the value, so "same upazila" checks (M19.09) keep working. A former name
    kept in an old record picks the place under its present name (batch 50).
--}}
<select id="{{ $id }}" name="{{ $name }}" @if (! empty($required)) required @endif class="{{ $class ?? 'input' }}" data-upazila-for="{{ $districtId }}">
    <option value="">{{ __('location.upazila_pick') }}</option>
    @foreach (Locations::grouped() as $division => $districts)
        @foreach ($districts as $key => $districtName)
            <optgroup label="{{ $districtName }}" data-district="{{ $key }}">
                @php $now = $selected === '' ? '' : Upazilas::current($key, $selected); @endphp
                @foreach (Upazilas::of($key) as [$bn, $enName])
                    <option value="{{ $bn }}" @selected($now === $bn)>{{ $en ? $enName : $bn }}</option>
                @endforeach
            </optgroup>
        @endforeach
    @endforeach
</select>
<script>
    (() => {
        const select = document.getElementById(@js($id));
        const district = document.getElementById(@js($districtId));
        if (!select || !district) return;
        const groups = [...select.querySelectorAll('optgroup')].map((g) => g.cloneNode(true));
        const pick = select.querySelector('option[value=""]').cloneNode(true);
        const first = new Option(@js(__('location.district_first')), '');
        const fill = () => {
            const keep = select.value;
            const group = groups.find((g) => g.dataset.district === district.value);
            select.replaceChildren(group ? pick.cloneNode(true) : first.cloneNode(true));
            if (group) [...group.children].forEach((o) => select.append(o.cloneNode(true)));
            select.value = keep;
            if (select.value !== keep) select.value = '';
            select.disabled = !group;
        };
        district.addEventListener('change', fill);
        fill();
    })();
</script>
