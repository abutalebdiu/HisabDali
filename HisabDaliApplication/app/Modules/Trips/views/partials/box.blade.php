{{--
    M39.04 One box of a form that stands on a page with others like it: what was typed, and what was wrong with it, comes back
    only into the form that was sent (hidden "form"). Needs $form, $name, $label; may have $type (text, date, number, select),
    $value, $options, $help, $needed, $more (attributes). Added by hand (batch 24).
--}}
@php
    use App\Support\Display;
    $type = $type ?? 'text'; $dots = str_replace(['[', ']'], ['.', ''], $name); $mine = old('form') === $form;
    $id = $form.'-'.str_replace('.', '-', $dots); $wrong = $mine && $errors->has($dots);
    $now = $mine ? old($dots, $value ?? null) : ($value ?? null);
@endphp
<div>
    <label for="{{ $id }}" class="label">{{ $label }}@if ($needed ?? false) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
    @if ($type === 'select')
        <select id="{{ $id }}" name="{{ $name }}" @class(['input', 'input-error' => $wrong])>
            @if (! ($needed ?? false) || $now === null)<option value="">{{ __('ui.select_one') }}</option>@endif
            @foreach ($options as $key => $text)<option value="{{ $key }}" @selected((string) $now === (string) $key)>{{ $text }}</option>@endforeach
        </select>
    @else
        <input type="{{ $type === 'date' ? 'date' : 'text' }}" id="{{ $id }}" name="{{ $name }}" value="{{ $type === 'number' ? Display::number($now) : $now }}" @if ($type === 'number') inputmode="decimal" autocomplete="off" @endif @if ($type === 'date') max="{{ now('Asia/Dhaka')->toDateString() }}" @endif @if ($type === 'text') maxlength="{{ $max ?? 200 }}" @endif @class(['input', 'input-error' => $wrong])>
    @endif
    @if ($help ?? null)<p class="help">{{ $help }}</p>@endif
    @if ($wrong)<p class="error">{{ $errors->first($dots) }}</p>@endif
</div>
