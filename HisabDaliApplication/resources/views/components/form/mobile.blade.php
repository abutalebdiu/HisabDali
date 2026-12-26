{{--
    Mobile number input (SRS BR-TXT-04). Accepts 01XXXXXXXXX, +8801XXXXXXXXX,
    spaces, hyphens and Bangla digits; the server converts it to +8801XXXXXXXXX.

    <x-form.mobile name="mobile" label="মোবাইল নম্বর" required />
--}}
@props([
    'name',
    'label' => null,
    'value' => null,
    'help' => null,
])

@php
    $id = $attributes->get('id', str_replace(['.', '[', ']'], '_', $name));
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
@endphp

<div>
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }}@if ($attributes->has('required')) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
    @endif

    <input
        type="tel"
        id="{{ $id }}"
        name="{{ $name }}"
        value="{{ is_array(old($errorKey)) ? '' : old($errorKey, $value) }}"
        inputmode="tel"
        autocomplete="tel"
        maxlength="20"
        placeholder="০১৭১২৩৪৫৬৭৮"
        @error($errorKey) aria-invalid="true" aria-describedby="{{ $id }}_error" @enderror
        {{ $attributes->except('id')->class(['input', 'input-error' => $errors->has($errorKey)]) }}
    >

    @if ($help)
        <p class="help">{{ $help }}</p>
    @endif

    @error($errorKey)
        <p id="{{ $id }}_error" class="error">{{ $message }}</p>
    @enderror
</div>
