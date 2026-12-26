{{--
    Long text (notes, addresses).

    <x-form.textarea name="note" label="নোট" maxlength="2000" />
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
    $typed = is_array($typed = old($errorKey, $value)) ? '' : $typed; // batch 35: a list is no text
@endphp

<div class="sm:col-span-2">
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }}@if ($attributes->has('required')) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
    @endif

    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="3"
        @error($errorKey) aria-invalid="true" aria-describedby="{{ $id }}_error" @enderror
        {{ $attributes->except('id')->class(['input', 'input-error' => $errors->has($errorKey)]) }}
    >{{ $typed }}</textarea>

    @if ($help)
        <p class="help">{{ $help }}</p>
    @endif

    @error($errorKey)
        <p id="{{ $id }}_error" class="error">{{ $message }}</p>
    @enderror
</div>
