{{--
    M31.07 One type field from the form schema (used by <x-forms::fields>).
    Added by hand (batch 8). Input names match the old M31.06 component.

    field: one entry of FormSchema "fields"; definition: its FieldDefinition
    when known (for read-only values); values: the record's values; name: the
    JSONB form key; keys: every field key of the form (visible_if targets).
--}}
@props([
    'field',
    'definition' => null,
    'values' => [],
    'name' => 'attributes',
    'keys' => [],
])

@php
    use App\Support\Display;
    use App\Support\Fields\CustomFields;

    $key = $field['key'];
    $input = $name.'['.$key.']';
    $errorKey = $name.'.'.$key;
    $id = str_replace(['.', '[', ']'], '_', $name.'_'.$key);
    $label = $field['label'] !== '' ? $field['label'] : $key;
    $help = $field['help'] ?? null;
    $value = array_key_exists($key, $values) ? $values[$key] : ($field['default'] ?? null);
    $reqAttrs = $field['required'] ? ['required' => true] : [];
    $cond = $field['visible_if'] ?? null;
    $watch = null;
    if (is_array($cond) && ! empty($cond['field'])) {
        $watch = in_array($cond['field'], $keys, true) ? $name.'['.$cond['field'].']' : $cond['field'];
    }
    $wide = in_array($field['data_type'], ['long_text', 'multi_select'], true) || ! $field['known'];

    // Options: active ones, plus a retired one the record holds, marked (FR-M31.07-08).
    $held = \App\Support\TickBox::picked($errorKey, is_array($value) ? $value : ($value === null ? [] : [$value]));
    $options = [];
    foreach ((array) ($field['options'] ?? []) as $opt) {
        if ($opt['retired'] && ! in_array($opt['value'], $held, true)) {
            continue;
        }
        $options[$opt['value']] = $opt['label'].($opt['retired'] ? ' '.__('forms.option_retired') : '');
    }

    // min_field / max_field, checked in the browser too (FR-M31.07-04).
    $compare = [];
    foreach ((array) ($field['checks'] ?? []) as $check) {
        if (in_array($check['rule'], ['min_field', 'max_field'], true)) {
            $otherLabel = app()->getLocale() === 'en' ? ($check['field_label_en'] ?: $check['field_label_bn']) : ($check['field_label_bn'] ?: $check['field_label_en']);
            $isDate = $field['data_type'] === 'date';
            $direction = $check['rule'] === 'min_field' ? 'min' : 'max';
            $message = $direction === 'min'
                ? __($isDate ? 'forms.validation.not_before_field' : 'forms.validation.not_less_than_field', ['field' => $otherLabel])
                : __($isDate ? 'forms.validation.not_after_field' : 'forms.validation.not_more_than_field', ['field' => $otherLabel]);
            $compare[] = ['name' => $name.'['.$check['field'].']', 'direction' => $direction, 'kind' => $isDate ? 'date' : 'number', 'message' => $message];
        }
    }
    $compareAttrs = $compare !== [] ? ['data-compare' => json_encode($compare, JSON_UNESCAPED_UNICODE)] : [];

    $shown = function () use ($definition, $value, $field) {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }

        return $definition ? \App\Modules\Forms\Support\FormSchema::displayValue($definition, $value) : (is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE));
    };
@endphp

<div @class(['sm:col-span-2' => $wide])
     data-field="{{ $key }}"
     @if ($watch) data-visible-field="{{ $watch }}" data-visible-in="{{ implode(',', (array) ($cond['in'] ?? [])) }}" data-visible-filled="{{ ! empty($cond['filled']) ? '1' : '' }}" @endif>
    @if (! $field['known'])
        {{-- A data type this build does not know: text only (MSG-M31.07-03). --}}
        <p class="label">{{ $label }}</p>
        <p class="text-sm text-gray-900">{{ is_scalar($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE) }}</p>
        <p class="help">{{ __('forms.update_app') }}</p>
    @elseif ($field['read_only'])
        {{-- Computed by the server (rules.system): shown, never sent (FR-M31.07-06). --}}
        @php $text = $shown(); @endphp
        <p class="label">{{ $label }}</p>
        <p class="text-sm text-gray-900 min-h-12 flex items-center rounded-lg bg-gray-50 px-3">{{ $text !== '' ? $text : __('forms.not_set') }}</p>
        <p class="help">{{ $help ?: __('forms.read_only') }}</p>
    @else
        @switch($field['data_type'])
            @case('long_text')
                <x-form.textarea :name="$input" :id="$id" :label="$label" :value="is_scalar($value) ? $value : null" :help="$help" maxlength="{{ $field['max_length'] }}" {{ $attributes->only([])->merge($reqAttrs) }} />
                @break

            @case('number')
            @case('integer')
                <x-form.number :name="$input" :id="$id" :label="$label.($field['unit'] ? ' ('.CustomFields::unitName((string) $field['unit']).')' : '')" :value="is_scalar($value) ? $value : null" :help="$help" :decimals="(int) $field['decimals']" {{ $attributes->only([])->merge($reqAttrs + $compareAttrs) }} />
                @break

            @case('date')
                <x-form.text type="date" :name="$input" :id="$id" :label="$label" :value="is_scalar($value) ? $value : null" :help="$help" {{ $attributes->only([])->merge($reqAttrs + $compareAttrs) }} />
                @break

            @case('select')
                <x-form.select :name="$input" :id="$id" :label="$label" :value="is_scalar($value) ? $value : null" :help="$help" :options="$options" {{ $attributes->only([])->merge($reqAttrs) }} />
                @break

            @case('multi_select')
                @php $hasError = $errors->has($errorKey) || $errors->has($errorKey.'.*'); @endphp
                <fieldset @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}_error" @endif>
                    <legend class="label">{{ $label }}@if ($field['required']) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</legend>
                    {{ \App\Support\TickBox::mark($errorKey) }}
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($options as $optKey => $optLabel)
                            <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 min-h-12 text-sm hover:bg-gray-50">
                                <input type="checkbox" name="{{ $input }}[]" value="{{ $optKey }}" @checked(in_array((string) $optKey, $held, true))
                                       class="size-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">
                                <span>{{ $optLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                    @if ($help)
                        <p class="help">{{ $help }}</p>
                    @endif
                    @if ($hasError)
                        <p id="{{ $id }}_error" class="error">{{ $errors->first($errorKey) ?: $errors->first($errorKey.'.*') }}</p>
                    @endif
                </fieldset>
                @break

            @case('bool')
                {{-- An unticked box sends the hidden "0", so "no" is saved as false. --}}
                <input type="hidden" name="{{ $input }}" value="0">
                <x-form.checkbox :name="$input" :id="$id" :label="$label" :checked="(bool) $value" :help="$help" />
                @break

            @case('unit')
                @php
                    $units = collect($field['units'] ?? [])->pluck('label', 'value')->all();
                    $amount = is_array($value) ? ($value['value'] ?? null) : null;
                    $unit = (string) old($errorKey.'.unit', is_array($value) && ! empty($value['unit']) ? $value['unit'] : ((string) ($field['rules']['unit'] ?? '') ?: array_key_first($units)));
                    $error = $errors->first($errorKey.'.value') ?: $errors->first($errorKey.'.unit') ?: $errors->first($errorKey);
                @endphp
                <div>
                    <label for="{{ $id }}_value" class="label">{{ $label }}@if ($field['required']) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
                    <div class="flex gap-2">
                        <input type="text" id="{{ $id }}_value" name="{{ $input }}[value]" value="{{ old($errorKey.'.value', Display::number($amount)) }}"
                               inputmode="decimal" autocomplete="off" pattern="[0-9০-৯.,\s]*" @if ($field['required']) required @endif
                               @if ($error) aria-invalid="true" aria-describedby="{{ $id }}_error" @endif
                               @class(['input flex-1', 'input-error' => (bool) $error])>
                        <select name="{{ $input }}[unit]" aria-label="{{ __('custom_fields.unit') }}" @class(['input !w-auto', 'input-error' => $errors->has($errorKey.'.unit')])>
                            @foreach ($units as $unitKey => $unitName)
                                <option value="{{ $unitKey }}" @selected($unit === (string) $unitKey)>{{ $unitName }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if ($help)
                        <p class="help">{{ $help }}</p>
                    @endif
                    @if ($error)
                        <p id="{{ $id }}_error" class="error">{{ $error }}</p>
                    @endif
                </div>
                @break

            @default
                <x-form.text :name="$input" :id="$id" :label="$label" :value="is_scalar($value) ? $value : null" :help="$help" maxlength="{{ $field['max_length'] }}" {{ $attributes->only([])->merge($reqAttrs) }} />
        @endswitch
    @endif
</div>
