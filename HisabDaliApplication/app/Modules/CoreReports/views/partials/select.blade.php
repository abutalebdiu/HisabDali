{{--
    M23.02 One filter select of a report form. Added by hand.
    Include: @include('core_reports::partials.select', ['name' => 'filter[party_id]', 'id' => 'f_party',
             'label' => ..., 'options' => [value => text], 'value' => current, 'all' => text|null, 'multiple' => bool])
--}}
@php
    $multiple = $multiple ?? false;
    $values = array_map('strval', (array) ($value ?? []));
@endphp
<div class="min-w-0">
    <label for="{{ $id }}" class="label">{{ $label }}</label>
    <select id="{{ $id }}" name="{{ $name }}{{ $multiple ? '[]' : '' }}" class="input max-w-full sm:max-w-xs" @if ($multiple) multiple size="4" @endif>
        @if (($all ?? null) !== null && ! $multiple)
            <option value="">{{ $all }}</option>
        @endif
        @foreach ($options as $v => $text)
            <option value="{{ $v }}" @selected(in_array((string) $v, $values, true))>{{ $text }}</option>
        @endforeach
    </select>
</div>
