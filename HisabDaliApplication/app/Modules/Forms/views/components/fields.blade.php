{{--
    M31.07 Type fields of a form, drawn on the web from the form schema the
    app also receives (App\Modules\Forms\Support\FormSchema). Added by hand (batch 8).

    <x-forms::fields :definitions="$defs" :values="$plot->attributes ?? []" />
    <x-forms::fields :schema="FormSchema::forBusiness('asset/land', $business)" :definitions="$defs" name="preview" />

    - definitions: as for <x-form.custom-fields> (CustomFields::forBusiness() or forType());
    - schema: optional; built from the definitions when left out;
    - values: what the record holds now; empty when adding;
    - name: form key of the JSONB column, "attributes" by default. Inputs are
      named exactly as the old component names them (attributes[key],
      attributes[key][], attributes[key][value|unit]), so form requests and
      CustomFields::normalize/rules/cast need no change.

    What it adds to the old component (SRS M31.07):
    - required fields and the first `more_after` optional ones are shown; the
      rest sit under "আরও তথ্য (ঐচ্ছিক)", open when one of them holds a value
      or an error (FR-M31.07-03);
    - system fields show their value read-only and send nothing (FR-M31.07-06);
    - retired options are offered only to a record that holds one, marked
      "(বাদ দেওয়া বিকল্প)" (FR-M31.07-08);
    - a field hidden by visible_if has its inputs disabled, so it is not
      checked by the browser and not sent (FR-M31.07-05);
    - min_field / max_field are checked in the browser too (FR-M31.07-04);
    - retired fields that still hold a value are listed under "পুরনো তথ্য";
    - a data type this build does not know is shown as text with MSG-M31.07-03.
--}}
@props([
    'definitions' => [],
    'schema' => null,
    'values' => [],
    'name' => 'attributes',
])

@php
    use App\Modules\Forms\Support\FormSchema;

    $values = is_array($values) ? $values : [];
    $defs = collect($definitions)->filter(fn ($f) => $f instanceof \App\Models\FieldDefinition)->keyBy('field_key')->all();
    $schema = is_array($schema) ? $schema : FormSchema::fromDefinitions($defs, app()->getLocale());
    $fields = collect($schema['fields'] ?? []);
    $keys = $fields->pluck('key')->all();
    $main = $fields->where('group', 'main')->values();
    $more = $fields->where('group', 'more')->values();
    $oldFields = FormSchema::oldFields((string) ($schema['entity'] ?? ''), $schema['type_key'] ?? null, $values);
    $boxId = 'form_fields_'.str_replace(['.', '[', ']'], '_', $name);
    $moreOpen = $more->contains(function ($f) use ($values, $errors, $name) {
        $v = $values[$f['key']] ?? null;

        return ($v !== null && $v !== '' && $v !== [] && $v !== false)
            || $errors->has($name.'.'.$f['key']) || $errors->has($name.'.'.$f['key'].'.*')
            || old($name.'.'.$f['key']) !== null;
    });
@endphp

@if ($fields->isNotEmpty() || $oldFields !== [])
<div class="grid gap-4 sm:grid-cols-2 sm:col-span-2" id="{{ $boxId }}" data-form-fields>
    @foreach ($main as $field)
        <x-forms::field :field="$field" :definition="$defs[$field['key']] ?? null" :values="$values" :name="$name" :keys="$keys" />
    @endforeach

    @if ($more->isNotEmpty())
        <details class="sm:col-span-2 rounded-lg border border-gray-200" @if ($moreOpen) open @endif>
            <summary class="cursor-pointer select-none px-4 py-3 text-sm font-medium text-gray-700 min-h-12 flex items-center">{{ __('forms.more_info') }}</summary>
            <div class="grid gap-4 sm:grid-cols-2 px-4 pb-4">
                @foreach ($more as $field)
                    <x-forms::field :field="$field" :definition="$defs[$field['key']] ?? null" :values="$values" :name="$name" :keys="$keys" />
                @endforeach
            </div>
        </details>
    @endif

    @if ($oldFields !== [])
        <div class="sm:col-span-2 rounded-lg bg-gray-50 px-4 py-3">
            <p class="text-sm font-medium text-gray-700">{{ __('forms.old_values') }}</p>
            <dl class="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-2 text-sm">
                @foreach ($oldFields as $old)
                    <div>
                        <dt class="text-gray-500">{{ $old['label'] }}</dt>
                        <dd class="text-gray-900">{{ $old['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @endif
</div>

<script>
    (() => {
        const box = document.getElementById(@json($boxId));
        if (!box) return;
        const form = box.closest('form') || document;
        const valueOf = (name) => {
            const els = form.querySelectorAll(`[name="${CSS.escape(name)}"]`);
            const picked = [...els].filter((el) => !el.disabled && ((el.type === 'checkbox' || el.type === 'radio') ? el.checked : true));
            return picked.length ? picked[picked.length - 1].value : '';
        };
        const toNumber = (v) => {
            const s = String(v || '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '');
            return s === '' || isNaN(Number(s)) ? null : Number(s);
        };
        const visibility = () => box.querySelectorAll('[data-visible-field]').forEach((wrap) => {
            const v = valueOf(wrap.dataset.visibleField);
            const allowed = (wrap.dataset.visibleIn || '').split(',').filter(Boolean);
            const hide = wrap.dataset.visibleFilled ? v === '' : !allowed.includes(v);
            wrap.hidden = hide;
            wrap.querySelectorAll('input, select, textarea').forEach((el) => { el.disabled = hide; });
        });
        const compare = () => box.querySelectorAll('[data-compare]').forEach((input) => {
            input.setCustomValidity('');
            if (input.disabled || input.value === '') return;
            for (const rule of JSON.parse(input.dataset.compare)) {
                const other = form.querySelector(`[name="${CSS.escape(rule.name)}"]`);
                if (!other || other.disabled || other.value === '') continue;
                const [a, b] = rule.kind === 'date' ? [input.value, other.value] : [toNumber(input.value), toNumber(other.value)];
                if (a === null || b === null) continue;
                if ((rule.direction === 'min' && a < b) || (rule.direction === 'max' && a > b)) {
                    input.setCustomValidity(rule.message);
                    break;
                }
            }
        });
        form.addEventListener('change', () => { visibility(); compare(); });
        form.addEventListener('input', compare);
        visibility();
        compare();
    })();
</script>
@endif
