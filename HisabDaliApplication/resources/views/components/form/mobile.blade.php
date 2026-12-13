{{--
    Mobile number input (SRS BR-TXT-04). Accepts 01XXXXXXXXX, +8801XXXXXXXXX,
    spaces, hyphens and Bangla digits; the server converts it to +8801XXXXXXXXX.

    <x-form.mobile name="mobile" label="মোবাইল নম্বর" required />
--}}
@props([
    'name',
    'label' => null,
    'value' => null,
])

@php
    $id = $attributes->get('id', str_replace(['.', '[', ']'], '_', $name));
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
@endphp

<div>
    @if ($label)
        <label for="{{ $id }}">{{ $label }}</label>
    @endif

    <input
        type="tel"
        id="{{ $id }}"
        name="{{ $name }}"
        value="{{ old($errorKey, $value) }}"
        inputmode="tel"
        autocomplete="tel"
        maxlength="20"
        placeholder="০১৭১২৩৪৫৬৭৮"
        @error($errorKey) aria-invalid="true" aria-describedby="{{ $id }}_error" @enderror
        {{ $attributes->except('id') }}
    >

    @error($errorKey)
        <p id="{{ $id }}_error" class="text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
