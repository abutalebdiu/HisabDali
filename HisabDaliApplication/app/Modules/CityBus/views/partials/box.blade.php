{{--
    M40.03 One box of a form that stands on a page with others: what was typed, and what was wrong with it, comes back only into
    the form that was sent (hidden "form"). Needs $form, $name, $label; may have $type (text, date, time, number, select), $value,
    $options, $empty (first line of a select), $help, $needed, $max. Added by hand (batch 26).
--}}
@php
    use App\Support\Display;
    $type = $type ?? 'text'; $dots = str_replace(['[', ']'], ['.', ''], $name); $mine = old('form') === $form;
    $id = $form.'-'.str_replace('.', '-', $dots); $wrong = $mine && $errors->has($dots);
    $now = $mine ? old($dots) : ($value ?? null);
@endphp
<div>
    <label for="{{ $id }}" class="label">{{ $label }}@if ($needed ?? false) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
    @if ($type === 'select')
        <select id="{{ $id }}" name="{{ $name }}" @class(['input', 'input-error' => $wrong])>
            @if (($empty ?? '') !== false)<option value="">{{ ($empty ?? '') ?: __('ui.select_one') }}</option>@endif
            @foreach ($options as $key => $text)<option value="{{ $key }}" @selected((string) $now === (string) $key)>{{ $text }}</option>@endforeach
        </select>
    @else
        <input type="{{ in_array($type, ['date', 'time'], true) ? $type : 'text' }}" id="{{ $id }}" name="{{ $name }}" value="{{ $type === 'number' ? Display::number($now) : $now }}" @if ($type === 'number') inputmode="decimal" autocomplete="off" @endif @if ($type === 'text') maxlength="{{ $max ?? 200 }}" @endif @class(['input', 'input-error' => $wrong])>
    @endif
    @if ($help ?? null)<p class="help">{{ $help }}</p>@endif
    @if ($wrong)<p class="error">{{ $errors->first($dots) }}</p>@endif
</div>
