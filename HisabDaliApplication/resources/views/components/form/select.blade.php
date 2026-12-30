{{--
    Drop-down list. Options are key => label; labels come from the language file.

    <x-form.select name="dimension" label="মাপের ধরন" :options="__('units.options.dimension')" required />
--}}
@props([
    'name',
    'label' => null,
    'value' => null,
    'options' => [],
    'help' => null,
])

@php
    $id = $attributes->get('id', str_replace(['.', '[', ']'], '_', $name));
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $selected = is_array($selected = old($errorKey, $value)) ? '' : (string) $selected; // batch 35: a list is no choice
@endphp

<div>
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }}@if ($attributes->has('required')) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
    @endif

    <select
        id="{{ $id }}"
        name="{{ $name }}"
        @error($errorKey) aria-invalid="true" aria-describedby="{{ $id }}_error" @enderror
        {{ $attributes->except('id')->class(['input', 'input-error' => $errors->has($errorKey)]) }}
    >
        <option value="">{{ __('ui.select_one') }}</option>
        @foreach (collect($options)->all() as $key => $text)
            @if (is_array($text)){{-- a group with its own options (batch 50) --}}
                <optgroup label="{{ $key }}">
                    @foreach ($text as $k => $t)<option value="{{ $k }}" @selected($selected === (string) $k)>{{ $t }}</option>@endforeach
                </optgroup>
            @else
                <option value="{{ $key }}" @selected($selected === (string) $key)>{{ $text }}</option>
            @endif
        @endforeach
    </select>

    @if ($help)
        <p class="help">{{ $help }}</p>
    @endif

    @error($errorKey)
        <p id="{{ $id }}_error" class="error">{{ $message }}</p>
    @enderror
</div>
