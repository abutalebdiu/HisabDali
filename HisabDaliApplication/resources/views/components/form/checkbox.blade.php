{{--
    Yes/no tick box. An unticked box sends nothing; the form request reads it as false.

    <x-form.checkbox name="is_base" label="মূল একক" :checked="$unit->is_base" />
--}}
@props([
    'name',
    'label' => null,
    'checked' => false,
    'help' => null,
])

@php
    $id = $attributes->get('id', str_replace(['.', '[', ']'], '_', $name));
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $isChecked = \App\Support\TickBox::on($errorKey, $checked);
@endphp

<div class="flex items-start gap-2 pt-6">
    @unless ($attributes->get('disabled')){{ \App\Support\TickBox::mark($errorKey) }}@endunless
    <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($isChecked)
           @error($errorKey) aria-invalid="true" aria-describedby="{{ $id }}_error" @enderror
           {{ $attributes->except('id')->class(['mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600']) }}>
    <div>
        <label for="{{ $id }}" class="text-sm font-medium text-gray-700">{{ $label }}</label>
        @if ($help)
            <p class="help">{{ $help }}</p>
        @endif
        @error($errorKey)
            <p id="{{ $id }}_error" class="error">{{ $message }}</p>
        @enderror
    </div>
</div>
