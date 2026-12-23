{{--
    A group of tick boxes; the value is a list of keys. Options are key => label.

    <x-form.checkboxes name="roles" label="দায়িত্ব" :options="__('admins.options.roles')" :value="$admin->roles" required />
--}}
@props([
    'name',
    'label' => null,
    'value' => [],
    'options' => [],
    'help' => null,
])

@php
    $id = str_replace(['.', '[', ']'], '_', $name);
    $checked = \App\Support\TickBox::picked($name, (array) ($value ?? []));
    $hasError = $errors->has($name) || $errors->has($name.'.*');
@endphp

<fieldset class="sm:col-span-2" @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}_error" @endif>
    @if ($label)
        <legend class="label">{{ $label }}@if ($attributes->has('required')) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</legend>
    @endif

    {{ \App\Support\TickBox::mark($name) }}
    <div class="grid gap-2 sm:grid-cols-2">
        @foreach ((array) $options as $key => $text)
            <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50">
                <input type="checkbox" name="{{ $name }}[]" value="{{ $key }}" @checked(in_array((string) $key, $checked, true))
                       class="mt-0.5 size-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">
                <span>{{ $text }}</span>
            </label>
        @endforeach
    </div>

    @if ($help)
        <p class="help">{{ $help }}</p>
    @endif

    @if ($hasError)
        <p id="{{ $id }}_error" class="error">{{ $errors->first($name) ?: $errors->first($name.'.*') }}</p>
    @endif
</fieldset>
