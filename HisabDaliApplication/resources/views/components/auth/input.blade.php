{{--
    Large, touch-friendly input for the sign-in pages: an icon on the left,
    the field, and for passwords a show / hide button on the right.
    Same name, rules and error message as x-form.text.

    <x-auth.input name="mobile" icon="phone" type="tel" :label="__('site.auth.mobile')" required />
    <x-auth.input name="password" icon="lock" type="password" toggle :label="__('site.auth.password')" required />
--}}
@props([
    'name',
    'label' => null,
    'value' => null,
    'help' => null,
    'icon' => null,
    'type' => 'text',
    'toggle' => false,
])

@php
    $id = $attributes->get('id', str_replace(['.', '[', ']'], '_', $name));
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $hasError = $errors->has($errorKey);
    $describedBy = trim(($help ? $id.'_help ' : '').($hasError ? $id.'_error' : ''));
@endphp

<div>
    @if ($label)
        <label for="{{ $id }}" class="label">{{ $label }}@if ($attributes->has('required')) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
    @endif

    <div @class(['flex h-12 items-center rounded-lg border bg-white focus-within:border-emerald-600 focus-within:ring-2 focus-within:ring-emerald-600/20', 'border-red-500' => $hasError, 'border-gray-300' => ! $hasError])>
        @if ($icon)
            <span class="flex h-full w-11 shrink-0 items-center justify-center text-gray-400">@include('site.partials.icon', ['name' => $icon])</span>
        @endif

        <input
            type="{{ $type }}"
            id="{{ $id }}"
            name="{{ $name }}"
            @if ($type !== 'password') value="{{ old($errorKey, $value) }}" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @if ($hasError) aria-invalid="true" @endif
            {{ $attributes->except('id')->class(['h-full w-full min-w-0 flex-1 rounded-lg bg-transparent pr-3 text-base text-gray-900 outline-none', 'pl-3' => ! $icon]) }}
        >

        @if ($toggle)
            <button type="button" class="flex h-full w-11 shrink-0 items-center justify-center text-gray-400 hover:text-emerald-700" aria-label="{{ __('site.auth.show_password') }}" aria-pressed="false"
                onclick="const i = document.getElementById('{{ $id }}'); i.type = i.type === 'password' ? 'text' : 'password'; this.setAttribute('aria-pressed', i.type === 'text');">
                @include('site.partials.icon', ['name' => 'eye'])
            </button>
        @endif
    </div>

    @if ($help)
        <p id="{{ $id }}_help" class="help">{{ $help }}</p>
    @endif

    @if ($hasError)
        <p id="{{ $id }}_error" class="error">{{ $errors->first($errorKey) }}</p>
    @endif
</div>
