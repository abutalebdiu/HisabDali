{{--
    Number input that accepts Bangla and English digits (SRS BR-TXT-03).
    type="number" is not used on purpose: browsers refuse "৫০০" in it.
    The server converts the digits (App\Http\Requests\Concerns\NormalizesBanglaInput).

    <x-form.number name="amount" label="টাকা" :decimals="2" required />
--}}
@props([
    'name',
    'label' => null,
    'value' => null,
    'decimals' => 2,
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
        type="text"
        id="{{ $id }}"
        name="{{ $name }}"
        value="{{ old($errorKey, $value) }}"
        inputmode="{{ $decimals > 0 ? 'decimal' : 'numeric' }}"
        autocomplete="off"
        pattern="[0-9০-৯.,\s]*"
        @error($errorKey) aria-invalid="true" aria-describedby="{{ $id }}_error" @enderror
        {{ $attributes->except('id') }}
    >

    @error($errorKey)
        <p id="{{ $id }}_error" class="text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>
