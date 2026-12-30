<?php

namespace App\Support\Fields;

use App\Models\Business;
use App\Models\FieldDefinition;
use App\Models\Unit;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * M31.06 The extra JSONB fields of a type, for any module's form and API
 * (SRS Part 2b M31.06 "FieldValidator"; forms drawn from them are M31.07).
 *
 * In a FormRequest (the JSONB column posted as "attributes"):
 *
 *     private function customFields(): Collection
 *     {
 *         return CustomFields::forType('asset/machine', CurrentBusiness::get()?->type);
 *     }
 *
 *     protected function prepareForValidation(): void
 *     {
 *         parent::prepareForValidation();
 *         $this->merge(['attributes' => CustomFields::normalize($this->customFields(), $this->input('attributes'))]);
 *     }
 *
 *     public function rules(): array
 *     {
 *         return [
 *             'name' => [...],
 *             ...CustomFields::rules($this->customFields(), 'attributes', $asset?->attributes ?? [], $asset?->created_at),
 *         ];
 *     }
 *
 *     public function attributes(): array
 *     {
 *         return [...CustomFields::attributes($this->customFields())];
 *     }
 *
 * and in the controller:
 *
 *     $asset->attributes = CustomFields::cast($defs, $request->validated('attributes', []), $asset->attributes ?? []);
 *
 * In the Blade form:
 *
 *     <x-entity_types::custom-fields :definitions="$defs" :values="$asset->attributes ?? []" />
 *
 * Rules kept (SRS M31.06):
 *  - unknown keys are refused, naming the key (UNKNOWN_FIELD, FR-M31.06-02);
 *    keys the record already holds (a retired field) stay allowed;
 *  - a field whose visible_if is false is dropped before saving;
 *  - a system field sent by the form is ignored (the server computes it);
 *  - Bangla digits are turned into English before checking (§3.0.9);
 *  - a field made required later does not apply to a record made before
 *    that (rules.required_from, BR-M31.06-03);
 *  - a retired option stays valid on a record that holds it (FR-M31.06-04);
 *  - numbers are stored as JSON numbers rounded to their decimals (FR-M31.06-07);
 *  - the whole JSONB value is refused above 64 KB.
 */
class CustomFields
{
    /** @var array<string, Collection<string, FieldDefinition>> definitions per (entity, type), for this request */
    private static array $cache = [];

    /** @var array<string, array<string, string>> unit options per dimension and language */
    private static array $units = [];

    /**
     * "asset/land", "asset.land" or "asset" (only the entity's "*" fields).
     *
     * @return array{0: string, 1: ?string} [entity, type_key]
     */
    public static function parseKey(string $entityTypeKey): array
    {
        $parts = preg_split('/[\/.]/', trim($entityTypeKey), 2) ?: [];
        $entity = (string) ($parts[0] ?? '');
        $type = isset($parts[1]) && $parts[1] !== '' && $parts[1] !== FieldDefinition::ALL_TYPES ? $parts[1] : null;

        return [$entity, $type];
    }

    /**
     * The active fields of a type, its own and the entity's "*" fields, in
     * order, keyed by field_key. With a business type, only the fields for
     * every business type or for that one; with null, every field.
     *
     * @return Collection<string, FieldDefinition>
     */
    public static function forType(string $entityTypeKey, ?string $businessTypeKey = null): Collection
    {
        return self::load($entityTypeKey)
            ->filter(fn (FieldDefinition $f) => $f->appliesTo($businessTypeKey));
    }

    /**
     * forType() for one business: its type, and only the fields whose module
     * is on for it (a switched-off module's fields are not offered; stored
     * values stay).
     *
     * @return Collection<string, FieldDefinition>
     */
    public static function forBusiness(string $entityTypeKey, Business $business): Collection
    {
        $on = self::modulesOn($business);

        return self::forType($entityTypeKey, $business->type)
            ->filter(fn (FieldDefinition $f) => in_array($f->module_key, $on, true));
    }

    /**
     * Module codes that are on for a business: switched on and reaching it
     * (its district, or chosen for the pilot, M24.10), plus the always-on modules.
     *
     * @return list<string>
     */
    public static function modulesOn(Business $business): array
    {
        $codes = array_unique([...ModuleCatalog::alwaysOn(), ...$business->enabledModules()]);

        return array_values(array_filter($codes, fn (string $code) => ModuleCatalog::reachesBusiness($code, $business)));
    }

    /** Keys of retired fields of a type (stored values stay and are shown read-only). @return list<string> */
    public static function retiredKeys(string $entityTypeKey): array
    {
        [$entity, $type] = self::parseKey($entityTypeKey);

        try {
            return FieldDefinition::query()
                ->whereNull('business_id')
                ->where('entity', $entity)
                ->whereIn('type_key', $type ? [$type, FieldDefinition::ALL_TYPES] : [FieldDefinition::ALL_TYPES])
                ->whereNotNull('retired_at')
                ->pluck('field_key')
                ->all();
        } catch (QueryException) {
            return [];
        }
    }

    /** Forget the definitions kept for this request (after an admin change). */
    public static function flush(): void
    {
        self::$cache = [];
        self::$units = [];
    }

    /**
     * Clean typed input before validation: Bangla digits in number, unit and
     * date fields, NFC and single spaces in text. Keys that are not fields
     * are left as sent, so the unknown-key rule can name them.
     *
     * @param  iterable<FieldDefinition>  $definitions
     * @return array<string, mixed>
     */
    public static function normalize(iterable $definitions, mixed $input): array
    {
        if (! is_array($input)) {
            return [];
        }

        foreach (self::keyed($definitions) as $key => $field) {
            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = $input[$key];

            $input[$key] = match ($field->data_type) {
                'number', 'integer' => BanglaInput::number($value),
                'date' => BanglaInput::digits(is_string($value) ? trim($value) : $value),
                'text', 'long_text' => BanglaInput::text($value),
                'unit' => is_array($value) ? ['value' => BanglaInput::number($value['value'] ?? null), 'unit' => $value['unit'] ?? null] : $value,
                'multi_select' => is_array($value) ? array_values(array_filter($value, fn ($v) => $v !== null && $v !== '')) : $value,
                default => $value,
            };
        }

        return $input;
    }

    /**
     * Laravel validation rules for the fields, keyed "<prefix>.<field_key>"
     * (or just "<field_key>" when $prefix is empty).
     *
     * @param  iterable<FieldDefinition>  $definitions
     * @param  array<string, mixed>  $existing  what the record holds now (editing); empty when adding
     * @param  DateTimeInterface|null  $recordCreatedAt  when the record being edited was made
     * @return array<string, list<mixed>>
     */
    public static function rules(iterable $definitions, string $prefix = 'attributes', array $existing = [], ?DateTimeInterface $recordCreatedAt = null): array
    {
        $fields = self::keyed($definitions);
        $name = fn (string $key) => $prefix === '' ? $key : $prefix.'.'.$key;
        $rules = [];

        if ($prefix !== '') {
            $known = array_unique([...array_keys($fields), ...array_keys($existing)]);
            $maxBytes = (int) config('hisabdali.entity_types.max_json_bytes', 65536);

            $rules[$prefix] = [
                'nullable',
                'array',
                function (string $attribute, mixed $value, \Closure $fail) use ($known): void {
                    $unknown = array_diff(array_map('strval', array_keys((array) $value)), $known);

                    if ($unknown !== []) {
                        $fail(__('custom_fields.unknown_field', ['keys' => implode(', ', $unknown)]));
                    }
                },
                function (string $attribute, mixed $value, \Closure $fail) use ($maxBytes): void {
                    if (strlen((string) json_encode($value, JSON_UNESCAPED_UNICODE)) > $maxBytes) {
                        $fail(__('custom_fields.too_large'));
                    }
                },
            ];
        }

        foreach ($fields as $key => $field) {
            $k = $name($key);

            if ($field->isSystem()) {
                $rules[$k] = ['exclude'];

                continue;
            }

            $hide = self::visibleIf($field, $fields, $name);
            $base = [...$hide, self::requiredRule($field, $recordCreatedAt)];
            $held = $existing[$key] ?? null;

            switch ($field->data_type) {
                case 'text':
                case 'long_text':
                    $rules[$k] = [...$base, ...FieldRules::shortText($field->maxLength())];

                    if (is_string($field->rule('pattern')) && $field->rule('pattern') !== '') {
                        $rules[$k][] = 'regex:/'.str_replace('/', '\/', $field->rule('pattern')).'/u';
                    }
                    break;

                case 'number':
                    $rules[$k] = [...$base, 'numeric', 'decimal:0,'.$field->decimals(), ...self::range($field)];
                    break;

                case 'integer':
                    $rules[$k] = [...$base, 'integer', ...self::range($field)];
                    break;

                case 'date':
                    $rules[$k] = [...$base, ...FieldRules::planDate(), ...self::dateRange($field, $fields, $name)];
                    break;

                case 'select':
                    $rules[$k] = [...$base, 'string', Rule::in(array_keys($field->options(is_string($held) ? [$held] : [])))];
                    break;

                case 'multi_select':
                    $allowed = array_keys($field->options(array_map('strval', (array) $held)));
                    $rules[$k] = [...$base, 'array', 'max:'.max(1, count($allowed))];
                    $rules[$k.'.*'] = [...$hide, 'distinct', Rule::in($allowed)];
                    break;

                case 'bool':
                    $rules[$k] = [...$base, 'boolean'];
                    break;

                case 'unit':
                    // The unit list always sends a unit, so only the value decides whether it is filled.
                    $rules[$k] = [...$hide, 'nullable', 'array'];
                    $rules[$k.'.value'] = [...$base, 'numeric', 'decimal:0,'.$field->decimals(), ...self::range($field)];
                    $rules[$k.'.unit'] = [...$hide, 'nullable', 'required_with:'.$k.'.value', Rule::in(array_keys(self::unitOptions((string) $field->rule('dimension', ''))))];
                    break;
            }
        }

        return $rules;
    }

    /**
     * Field labels for validation messages, keyed like rules().
     *
     * @param  iterable<FieldDefinition>  $definitions
     * @return array<string, string>
     */
    public static function attributes(iterable $definitions, string $prefix = 'attributes'): array
    {
        $out = [];

        foreach (self::keyed($definitions) as $key => $field) {
            $k = $prefix === '' ? $key : $prefix.'.'.$key;
            $out[$k] = $field->label();

            if ($field->data_type === 'unit') {
                $out[$k.'.value'] = $field->label();
                $out[$k.'.unit'] = $field->label();
            }
        }

        return $out;
    }

    /**
     * The JSONB array to save, from validated input. Values of fields that
     * are not in $definitions (retired fields, another business type's
     * fields, system fields) are kept from $existing, so old data is never
     * lost. Empty answers are left out.
     *
     * @param  iterable<FieldDefinition>  $definitions
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    public static function cast(iterable $definitions, mixed $input, array $existing = []): array
    {
        $fields = self::keyed($definitions);
        $input = is_array($input) ? $input : [];
        $out = $existing;

        foreach ($fields as $key => $field) {
            if ($field->isSystem()) {
                continue;
            }

            unset($out[$key]);

            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = self::castOne($field, $input[$key]);

            if ($value !== null) {
                $out[$key] = $value;
            }
        }

        ksort($out);

        return $out;
    }

    /** One stored value as the reader sees it: option labels, Bangla digits, unit names. */
    public static function display(FieldDefinition $field, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }

        $options = $field->options($field->optionKeys());

        return match ($field->data_type) {
            'bool' => $value ? __('ui.yes') : __('ui.no'),
            'select' => $options[(string) $value] ?? (string) $value,
            'multi_select' => implode(', ', array_map(fn ($v) => $options[(string) $v] ?? (string) $v, (array) $value)),
            'number', 'integer' => trim(Display::number(self::trimNumber($value)).' '.self::unitName((string) $field->rule('unit', ''))),
            'unit' => is_array($value) ? trim(Display::number(self::trimNumber($value['value'] ?? '')).' '.self::unitName((string) ($value['unit'] ?? ''))) : '',
            'date' => self::displayDate($value),
            default => is_scalar($value) ? (string) $value : '',
        };
    }

    /**
     * Units of one dimension, key => name in the page language, in order.
     *
     * @return array<string, string>
     */
    public static function unitOptions(string $dimension): array
    {
        $locale = app()->getLocale();
        $cacheKey = $dimension.'|'.$locale;

        if (! isset(self::$units[$cacheKey])) {
            try {
                self::$units[$cacheKey] = Unit::query()
                    ->where('dimension', $dimension)
                    ->orderBy('sort')
                    ->get()
                    ->mapWithKeys(fn (Unit $u) => [$u->key => $locale === 'en' ? $u->name_en : $u->name_bn])
                    ->all();
            } catch (QueryException) {
                self::$units[$cacheKey] = [];
            }
        }

        return self::$units[$cacheKey];
    }

    /** @return Collection<string, FieldDefinition> every active field of the type, any business type */
    private static function load(string $entityTypeKey): Collection
    {
        [$entity, $type] = self::parseKey($entityTypeKey);
        $cacheKey = $entity.'/'.($type ?? FieldDefinition::ALL_TYPES);

        if (! isset(self::$cache[$cacheKey])) {
            try {
                self::$cache[$cacheKey] = FieldDefinition::query()
                    ->whereNull('business_id')
                    ->whereNull('retired_at')
                    ->where('entity', $entity)
                    ->whereIn('type_key', $type ? [$type, FieldDefinition::ALL_TYPES] : [FieldDefinition::ALL_TYPES])
                    ->orderBy('sort')
                    ->orderBy('field_key')
                    ->get()
                    ->keyBy('field_key')
                    ->toBase();
            } catch (QueryException) {
                // Table not migrated yet: no extra fields.
                return collect();
            }
        }

        return self::$cache[$cacheKey];
    }

    /**
     * @param  iterable<FieldDefinition>  $definitions
     * @return array<string, FieldDefinition>
     */
    private static function keyed(iterable $definitions): array
    {
        $out = [];

        foreach ($definitions as $field) {
            if ($field instanceof FieldDefinition) {
                $out[$field->field_key] = $field;
            }
        }

        return $out;
    }

    /** "required", or "nullable" for a field made required after this record was made (BR-M31.06-03). */
    private static function requiredRule(FieldDefinition $field, ?DateTimeInterface $recordCreatedAt): string
    {
        if (! $field->isRequired()) {
            return 'nullable';
        }

        $from = $field->rule('required_from');

        if ($recordCreatedAt !== null && is_string($from) && $from !== '' && Carbon::parse($from)->greaterThan(Carbon::instance($recordCreatedAt))) {
            return 'nullable';
        }

        return 'required';
    }

    /**
     * visible_if: {field, in: [...]} or {field, filled: true}. The field may be
     * another JSONB field of the type or a core column of the record.
     *
     * @param  array<string, FieldDefinition>  $fields
     * @return list<string>
     */
    private static function visibleIf(FieldDefinition $field, array $fields, \Closure $name): array
    {
        $cond = $field->rule('visible_if');

        if (! is_array($cond) || empty($cond['field']) || ! is_string($cond['field'])) {
            return [];
        }

        $ref = isset($fields[$cond['field']]) ? $name($cond['field']) : $cond['field'];

        if (! empty($cond['filled'])) {
            return ['exclude_without:'.$ref];
        }

        $values = array_map('strval', (array) ($cond['in'] ?? []));

        return $values === [] ? [] : ['exclude_unless:'.$ref.','.implode(',', $values)];
    }

    /** @return list<string> */
    private static function range(FieldDefinition $field): array
    {
        $out = [];

        if (is_numeric($field->rule('min'))) {
            $out[] = 'min:'.$field->rule('min');
        }

        if (is_numeric($field->rule('max'))) {
            $out[] = 'max:'.$field->rule('max');
        }

        return $out;
    }

    /**
     * @param  array<string, FieldDefinition>  $fields
     * @return list<string>
     */
    private static function dateRange(FieldDefinition $field, array $fields, \Closure $name): array
    {
        $out = [];

        foreach (['min' => 'after_or_equal', 'max' => 'before_or_equal'] as $key => $rule) {
            $value = $field->rule($key);

            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $out[] = $rule.':'.$value;
            }
        }

        // min_field / max_field: another date of the same type (lease_to ≥ lease_from, BR-M31.07-04).
        foreach (['min_field' => 'after_or_equal', 'max_field' => 'before_or_equal'] as $key => $rule) {
            $other = $field->rule($key);

            if (is_string($other) && isset($fields[$other])) {
                $out[] = $rule.':'.$name($other);
            }
        }

        return $out;
    }

    private static function castOne(FieldDefinition $field, mixed $value): mixed
    {
        if ($field->data_type === 'bool') {
            return $value === null || $value === '' ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        return match ($field->data_type) {
            'number' => round((float) $value, $field->decimals()),
            'integer' => (int) $value,
            'multi_select' => array_values(array_unique(array_map('strval', (array) $value))),
            'unit' => is_array($value) && ($value['value'] ?? '') !== '' && ($value['value'] ?? null) !== null
                ? ['value' => round((float) $value['value'], $field->decimals()), 'unit' => (string) ($value['unit'] ?? $field->rule('unit', ''))]
                : null,
            default => is_scalar($value) ? (string) $value : null,
        };
    }

    private static function trimNumber(mixed $value): string
    {
        $text = (string) $value;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    /** Short name of a unit key in the page language ("কেজি", "শতাংশ"); the key itself when unknown. */
    public static function unitName(string $key): string
    {
        if ($key === '') {
            return '';
        }

        try {
            $unit = Unit::query()->where('key', $key)->first();
        } catch (QueryException) {
            return $key;
        }

        if (! $unit) {
            return $key;
        }

        return app()->getLocale() === 'en' ? (string) ($unit->symbol_en ?: $unit->name_en) : (string) ($unit->symbol_bn ?: $unit->name_bn);
    }

    private static function displayDate(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return is_scalar($value) ? (string) $value : '';
        }

        return Display::date(Carbon::createFromFormat('Y-m-d', $value));
    }
}
