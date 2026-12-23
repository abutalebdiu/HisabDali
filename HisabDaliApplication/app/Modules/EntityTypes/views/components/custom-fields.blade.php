{{--
    M31.06 The extra fields of a type (field definitions), drawn on any
    module's add or edit form. Added by hand (not generated).

    <x-entity_types::custom-fields :definitions="$defs" :values="$asset->attributes ?? []" />

    - definitions: from App\Support\Fields\CustomFields::forType('asset/machine', $business->type)
      (or forBusiness(), which also leaves out fields of modules that are off);
    - values: what the record holds now (its JSONB column); empty when adding;
    - name: the form key of the JSONB column, "attributes" by default
      (inputs are named attributes[horsepower], errors read attributes.horsepower).

    Check the input with CustomFields::normalize(), rules() and cast() in the
    form request and controller. System (computed) fields are not drawn.
    A field with "visible_if" hides itself while the other field does not
    match; the server drops its value then too.
--}}
@props([
    'definitions' => [],
    'values' => [],
    'name' => 'attributes',
])

@php
    use App\Support\Fields\CustomFields;
    $values = is_array($values) ? $values : [];
    $fields = collect($definitions)->filter(fn ($f) => $f instanceof \App\Models\FieldDefinition && ! $f->isSystem())->values();
    $keys = $fields->pluck('field_key')->all();
@endphp

@if ($fields->isNotEmpty())
<div class="grid gap-4 sm:grid-cols-2 sm:col-span-2" data-custom-fields>
    @foreach ($fields as $field)
        @php
            $key = $field->field_key;
            $input = $name.'['.$key.']';
            $errorKey = $name.'.'.$key;
            $id = str_replace(['.', '[', ']'], '_', $name.'_'.$key);
            $value = $values[$key] ?? $field->rule('default');
            $reqAttrs = $field->isRequired() ? ['required' => true] : [];
            $cond = $field->rule('visible_if');
            $watch = null;
            if (is_array($cond) && ! empty($cond['field'])) {
                $watch = in_array($cond['field'], $keys, true) ? $name.'['.$cond['field'].']' : $cond['field'];
            }
            $wide = in_array($field->data_type, ['long_text', 'multi_select'], true);
        @endphp

        <div @class(['sm:col-span-2' => $wide])
             @if ($watch) data-visible-field="{{ $watch }}" data-visible-in="{{ implode(',', (array) ($cond['in'] ?? [])) }}" data-visible-filled="{{ ! empty($cond['filled']) ? '1' : '' }}" @endif>
            @switch($field->data_type)
                @case('long_text')
                    <x-form.textarea :name="$input" :id="$id" :label="$field->label()" :value="$value" :help="$field->help()" maxlength="{{ $field->maxLength() }}" {{ $attributes->only([])->merge($reqAttrs) }} />
                    @break

                @case('number')
                @case('integer')
                    <x-form.number :name="$input" :id="$id" :label="$field->label().($field->rule('unit') ? ' ('.CustomFields::unitName((string) $field->rule('unit')).')' : '')" :value="$value" :help="$field->help()" :decimals="$field->decimals()" {{ $attributes->only([])->merge($reqAttrs) }} />
                    @break

                @case('date')
                    <x-form.text type="date" :name="$input" :id="$id" :label="$field->label()" :value="$value" :help="$field->help()" {{ $attributes->only([])->merge($reqAttrs) }} />
                    @break

                @case('select')
                    <x-form.select :name="$input" :id="$id" :label="$field->label()" :value="$value" :help="$field->help()" :options="$field->options(is_string($value) ? [$value] : [])" {{ $attributes->only([])->merge($reqAttrs) }} />
                    @break

                @case('multi_select')
                    @php
                        $checked = \App\Support\TickBox::picked($errorKey, (array) $value);
                        $hasError = $errors->has($errorKey) || $errors->has($errorKey.'.*');
                    @endphp
                    <fieldset @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}_error" @endif>
                        <legend class="label">{{ $field->label() }}@if ($field->isRequired()) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</legend>
                        {{ \App\Support\TickBox::mark($errorKey) }}
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($field->options($checked) as $optKey => $optLabel)
                                <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50">
                                    <input type="checkbox" name="{{ $input }}[]" value="{{ $optKey }}" @checked(in_array((string) $optKey, $checked, true))
                                           class="mt-0.5 size-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">
                                    <span>{{ $optLabel }}</span>
                                </label>
                            @endforeach
                        </div>
                        @if ($field->help())
                            <p class="help">{{ $field->help() }}</p>
                        @endif
                        @if ($hasError)
                            <p id="{{ $id }}_error" class="error">{{ $errors->first($errorKey) ?: $errors->first($errorKey.'.*') }}</p>
                        @endif
                    </fieldset>
                    @break

                @case('bool')
                    {{-- An unticked box sends the hidden "0", so "no" is saved as false. --}}
                    <input type="hidden" name="{{ $input }}" value="0">
                    <x-form.checkbox :name="$input" :id="$id" :label="$field->label()" :checked="(bool) $value" :help="$field->help()" />
                    @break

                @case('unit')
                    @php
                        $amount = is_array($value) ? ($value['value'] ?? null) : null;
                        $unitOptions = CustomFields::unitOptions((string) $field->rule('dimension', ''));
                        $unit = (string) old($errorKey.'.unit', is_array($value) && ! empty($value['unit']) ? $value['unit'] : ($field->rule('unit') ?: array_key_first($unitOptions)));
                        $error = $errors->first($errorKey.'.value') ?: $errors->first($errorKey.'.unit') ?: $errors->first($errorKey);
                    @endphp
                    <div>
                        <label for="{{ $id }}_value" class="label">{{ $field->label() }}@if ($field->isRequired()) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
                        <div class="flex gap-2">
                            <input type="text" id="{{ $id }}_value" name="{{ $input }}[value]" value="{{ old($errorKey.'.value', \App\Support\Display::number($amount)) }}"
                                   inputmode="decimal" autocomplete="off" pattern="[0-9০-৯.,\s]*" @if ($field->isRequired()) required @endif
                                   @if ($error) aria-invalid="true" aria-describedby="{{ $id }}_error" @endif
                                   @class(['input flex-1', 'input-error' => (bool) $error])>
                            <select name="{{ $input }}[unit]" aria-label="{{ __('custom_fields.unit') }}" @class(['input !w-auto', 'input-error' => $errors->has($errorKey.'.unit')])>
                                @foreach ($unitOptions as $unitKey => $unitName)
                                    <option value="{{ $unitKey }}" @selected($unit === (string) $unitKey)>{{ $unitName }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if ($field->help())
                            <p class="help">{{ $field->help() }}</p>
                        @endif
                        @if ($error)
                            <p id="{{ $id }}_error" class="error">{{ $error }}</p>
                        @endif
                    </div>
                    @break

                @default
                    <x-form.text :name="$input" :id="$id" :label="$field->label()" :value="is_scalar($value) ? $value : null" :help="$field->help()" maxlength="{{ $field->maxLength() }}" {{ $attributes->only([])->merge($reqAttrs) }} />
            @endswitch
        </div>
    @endforeach
</div>

<script>
    (() => {
        const box = document.currentScript.previousElementSibling;
        if (!box || !box.matches('[data-custom-fields]')) return;
        const form = box.closest('form') || document;
        const valueOf = (name) => {
            const els = form.querySelectorAll(`[name="${CSS.escape(name)}"]`);
            const picked = [...els].filter((el) => (el.type === 'checkbox' || el.type === 'radio') ? el.checked : true);
            return picked.length ? picked[picked.length - 1].value : '';
        };
        const update = () => box.querySelectorAll('[data-visible-field]').forEach((wrap) => {
            const v = valueOf(wrap.dataset.visibleField);
            const allowed = (wrap.dataset.visibleIn || '').split(',').filter(Boolean);
            wrap.hidden = wrap.dataset.visibleFilled ? v === '' : !allowed.includes(v);
        });
        form.addEventListener('change', update);
        update();
    })();
</script>
@endif
