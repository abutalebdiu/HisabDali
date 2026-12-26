{{--
    Number input that accepts Bangla and English digits (SRS BR-TXT-03).
    type="number" is not used on purpose: browsers refuse "৫০০" in it.
    The server converts the digits (App\Http\Requests\Concerns\NormalizesBanglaInput).
    A stored value is shown in Bangla digits when the page is in Bangla.

    <x-form.number name="amount" label="টাকা" :decimals="2" required />
--}}
@props([
    'name',
    'label' => null,
    'value' => null,
    'help' => null,
    'decimals' => 2,
])

@php
    $id = $attributes->get('id', str_replace(['.', '[', ']'], '_', $name));
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    // A list sent for this one box is no value (a request made by hand); batch 35.
    $typed = is_array($typed = old($errorKey, \App\Support\Display::number($value))) ? '' : $typed;
@endphp

<div>
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }}@if ($attributes->has('required')) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
    @endif

    <input
        type="text"
        id="{{ $id }}"
        name="{{ $name }}"
        value="{{ $typed }}"
        inputmode="{{ $decimals > 0 ? 'decimal' : 'numeric' }}"
        autocomplete="off"
        pattern="[0-9০-৯.,\s]*"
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
