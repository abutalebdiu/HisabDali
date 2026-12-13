@php use App\Support\Site\Locations; $selected = (string) ($selected ?? ''); @endphp
{{-- The 64 districts grouped by division (M03), for the buyer's location (M16.06) and the checkout address. --}}
<select id="{{ $id }}" name="{{ $name ?? 'district' }}" @if (! empty($required)) required @endif class="{{ $class ?? 'input' }}">
    <option value="">{{ $placeholder ?? __('site.shop.location_any') }}</option>
    @foreach (Locations::grouped() as $division => $districts)
        <optgroup label="{{ $division }}">
            @foreach ($districts as $key => $name)
                <option value="{{ $key }}" @selected($selected === $key)>{{ $name }}</option>
            @endforeach
        </optgroup>
    @endforeach
</select>
