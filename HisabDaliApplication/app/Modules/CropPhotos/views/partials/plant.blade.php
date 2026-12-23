{{-- Which plant: running crops of the own fields first, then all crops. Needs $plants (PlantChoice::options), $chosen. Added by hand (batch 25). --}}
@php $selected = (string) old('plant', $chosen ?? (count($plants['cycles']) === 1 ? array_key_first($plants['cycles']) : '')); @endphp
<div>
    <label for="plant" class="label">{{ __('crop_photos.fields.plant') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
    <select id="plant" name="plant" required @class(['input', 'input-error' => $errors->has('plant')]) @error('plant') aria-invalid="true" aria-describedby="plant_error" @enderror>
        <option value="">{{ __('ui.select_one') }}</option>
        @if ($plants['cycles'] !== [])
            <optgroup label="{{ __('crop_photos.plant_mine') }}">
                @foreach ($plants['cycles'] as $value => $name)<option value="{{ $value }}" @selected($selected === $value)>{{ $name }}</option>@endforeach
            </optgroup>
        @endif
        <optgroup label="{{ __('crop_photos.plant_all') }}">
            @foreach ($plants['crops'] as $value => $name)<option value="{{ $value }}" @selected($selected === $value)>{{ $name }}</option>@endforeach
        </optgroup>
    </select>
    @error('plant')<p id="plant_error" class="error">{{ $message }}</p>@enderror
</div>
