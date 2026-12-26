{{--
    Text input with label, help text and the field's error message.
    Also used for e-mail (type="email") and codes.

    <x-form.text name="name_bn" label="নাম (বাংলা)" maxlength="30" required />
--}}
@props([
    'name',
    'label' => null,
    'value' => null,
    'help' => null,
    'type' => 'text',
])

@php
    $id = $attributes->get('id', str_replace(['.', '[', ']'], '_', $name));
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $typed = is_array($typed = old($errorKey, $value)) ? '' : $typed; // batch 35: a list is no text
    $describedBy = trim(($help ? $id.'_help ' : '').($errors->has($errorKey) ? $id.'_error' : ''));
@endphp

<div>
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }}@if ($attributes->has('required')) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
    @endif

    <input
        type="{{ $type }}"
        id="{{ $id }}"
        name="{{ $name }}"
        value="{{ $typed }}"
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        @error($errorKey) aria-invalid="true" @enderror
        {{ $attributes->except('id')->class(['input', 'input-error' => $errors->has($errorKey)]) }}
    >

    @if ($help)
        <p id="{{ $id }}_help" class="help">{{ $help }}</p>
    @endif

    @error($errorKey)
        <p id="{{ $id }}_error" class="error">{{ $message }}</p>
    @enderror
</div>
