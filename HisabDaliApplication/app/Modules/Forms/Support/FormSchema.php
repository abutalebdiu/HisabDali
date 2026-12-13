<?php

namespace App\Modules\Forms\Support;

use App\Models\Business;
use App\Models\EntityType;
use App\Models\FieldDefinition;
use App\Support\Fields\CustomFields;
use App\Support\Fields\FieldsVersion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * M31.07 The form of a type, built from its field definitions, as one JSON
 * schema that the phone and the web both draw (SRS R1 Part 3a M31.07, Part 1
 * §4.5). Added by hand (batch 8). The phone keeps the schema with its
 * fields_version and draws forms offline (FR-M31.07-R04); the web draws the
 * same schema with <x-forms::fields>; PG-D13's preview uses it too.
 *
 *     FormSchema::forBusiness('asset/land', $business);      // enabled modules only (FR-M31.07-01)
 *     FormSchema::forPlatform('asset/land');                 // admin preview: every active field
 *     FormSchema::fromDefinitions($defs);                    // any list of definitions (web wrapper)
 *     FormSchema::bundle($business);                         // every type of the business, for sync
 *
 * One schema:
 *   entity, type_key, type {key, name_bn, name_en, name}, fields_version,
 *   schema_version, locale, more_after, etag,
 *   fields: [{ key, label_bn, label_en, label, help_bn, help_en, help,
 *              data_type, widget {app, web}, required, read_only (system),
 *              sort, group ("main" | "more"), scope ("type" | "entity"),
 *              module, default, visible_if, rules (as stored, cleaned),
 *              options [{value, label_bn, label_en, label, retired}],
 *              units [{value, label}] (unit fields), unit (number fields),
 *              checks [{rule, value…, message}] (FormRules::checks) }],
 *   messages: the core.validation.* and core.registry.form.* texts in both languages.
 *
 * Rules kept: retired fields and options are left out of new input
 * (FR-M31.07-R03, -08); order is sort, then field_key, core fields before
 * type fields (FR-M31.07-02; core fields are coded per screen); required
 * fields and the first `more_after` optional ones are "main", the rest
 * "more" (FR-M31.07-03; computed and visible_if fields stay "main" and are
 * not counted); labels fall back to the other language when empty
 * (FR-M31.07-R05); no reference data types exist (FR-M31.07-R01).
 *
 * Caching: built schemas are cached under their etag, made from the schema
 * version, fields.version (+1 on every type or field change, M31.06), the
 * entity and type, the business type, the modules on and the language; so a
 * change made on PG-D13 is served at once and a phone with the same etag
 * gets 304.
 */
final class FormSchema
{
    /** Phone and web widget per data type (Part 1 §4.5). */
    public const WIDGETS = [
        'text' => ['app' => 'text', 'web' => 'input'],
        'long_text' => ['app' => 'text_multiline', 'web' => 'textarea'],
        'number' => ['app' => 'number_decimal', 'web' => 'number'],
        'integer' => ['app' => 'number', 'web' => 'number'],
        'date' => ['app' => 'date_picker', 'web' => 'date'],
        'select' => ['app' => 'chips', 'web' => 'select'],
        'multi_select' => ['app' => 'checkbox_list', 'web' => 'checkboxes'],
        'bool' => ['app' => 'switch', 'web' => 'checkbox'],
        'unit' => ['app' => 'unit_picker', 'web' => 'unit'],
    ];

    /** Rule keys sent to clients (M31.06 keys plus the M31.07 additions, BR-M31.07-02 / -04). */
    public const RULE_KEYS = [
        'required', 'required_from', 'min', 'max', 'decimals', 'max_length', 'min_length', 'pattern', 'max_items',
        'dimension', 'unit', 'visible_if', 'min_date', 'max_date', 'min_field', 'max_field', 'default', 'system', 'ai_fillable',
    ];

    /**
     * The schema of a type for one business, or null when the type does not
     * exist, is retired, or its module is off for the business.
     *
     * @return array<string, mixed>|null
     */
    public static function forBusiness(string $entityTypeKey, Business $business, ?string $locale = null): ?array
    {
        [$entity, $type] = CustomFields::parseKey($entityTypeKey);
        $entityType = self::entityType($entity, $type);

        if ($entityType === false) {
            return null;
        }

        $on = CustomFields::modulesOn($business);

        if ($entityType !== null && $entityType->module_key && ! in_array($entityType->module_key, $on, true)) {
            return null;
        }

        $locale = self::locale($locale);
        $etag = self::etag($entity, $type, (string) $business->type, $on, $locale);

        return self::cached($etag, fn () => self::build(
            CustomFields::forBusiness($entityTypeKey, $business), $entity, $type, $entityType, $locale, $etag
        ));
    }

    /**
     * The schema with every active field of the type (all business types,
     * all modules), or only those of one business type. For the admin preview.
     *
     * @return array<string, mixed>|null
     */
    public static function forPlatform(string $entityTypeKey, ?string $businessType = null, ?string $locale = null): ?array
    {
        [$entity, $type] = CustomFields::parseKey($entityTypeKey);
        $entityType = self::entityType($entity, $type);

        if ($entityType === false) {
            return null;
        }

        $locale = self::locale($locale);
        $etag = self::etag($entity, $type, (string) $businessType, ['*'], $locale);

        return self::cached($etag, fn () => self::build(
            CustomFields::forType($entityTypeKey, $businessType), $entity, $type, $entityType, $locale, $etag
        ));
    }

    /**
     * A schema from any list of definitions (the web wrapper, previews).
     * Entity and type come from the first definition. Not cached.
     *
     * @param  iterable<FieldDefinition>  $definitions
     * @return array<string, mixed>
     */
    public static function fromDefinitions(iterable $definitions, ?string $locale = null): array
    {
        $fields = collect($definitions)->filter(fn ($f) => $f instanceof FieldDefinition)
            ->sortBy([['sort', 'asc'], ['field_key', 'asc']])
            ->keyBy('field_key');

        $first = $fields->first();
        $entity = $first?->entity ?? '';
        $type = $fields->first(fn (FieldDefinition $f) => $f->type_key !== FieldDefinition::ALL_TYPES)?->type_key;

        return self::build($fields, $entity, $type, null, self::locale($locale), null);
    }

    /**
     * Every active type of every entity (or of one entity) whose module is on
     * for the business, plus each entity's "*" fields: what the phone keeps.
     *
     * @return array{fields_version: int, schema_version: int, etag: string, locale: string, forms: list<array<string, mixed>>}
     */
    public static function bundle(Business $business, ?string $onlyEntity = null, ?string $locale = null): array
    {
        $locale = self::locale($locale);
        $on = CustomFields::modulesOn($business);

        try {
            $types = EntityType::query()->platform()->active()
                ->when($onlyEntity, fn ($q) => $q->where('entity', $onlyEntity))
                ->orderBy('entity')->orderBy('sort')->orderBy('type_key')
                ->limit((int) FormSettings::get('bundle_max_types'))
                ->get(['entity', 'type_key', 'module_key']);
        } catch (QueryException) {
            $types = collect();
        }

        $keys = [];
        foreach ($types as $t) {
            if (! $t->module_key || in_array($t->module_key, $on, true)) {
                $keys[] = $t->entity.'/'.$t->type_key;
            }
        }

        foreach (array_unique($types->pluck('entity')->all()) as $entity) {
            $keys[] = $entity;
        }

        $forms = [];
        foreach ($keys as $key) {
            $schema = self::forBusiness($key, $business, $locale);

            if ($schema !== null && ($schema['type_key'] !== null || $schema['fields'] !== [])) {
                $forms[] = $schema;
            }
        }

        return [
            'fields_version' => FieldsVersion::current(),
            'schema_version' => (int) FormSettings::get('schema_version'),
            'etag' => 'fb-'.substr(hash('sha256', implode('|', array_column($forms, 'etag'))), 0, 16),
            'locale' => $locale,
            'forms' => $forms,
        ];
    }

    /**
     * Retired fields of the type that the record still holds a value for, to
     * show read-only under "পুরনো তথ্য" (FR-M31.07-R03, FR-M31.07-13).
     *
     * @param  array<string, mixed>  $values
     * @return list<array{key: string, label: string, value: string}>
     */
    public static function oldFields(string $entity, ?string $type, array $values): array
    {
        $keys = array_keys(array_filter($values, fn ($v) => $v !== null && $v !== '' && $v !== []));

        if ($entity === '' || $keys === []) {
            return [];
        }

        try {
            $retired = FieldDefinition::query()->whereNull('business_id')->where('entity', $entity)
                ->whereIn('type_key', $type ? [$type, FieldDefinition::ALL_TYPES] : [FieldDefinition::ALL_TYPES])
                ->whereNotNull('retired_at')->whereIn('field_key', $keys)
                ->orderBy('sort')->orderBy('field_key')->get();
        } catch (QueryException) {
            return [];
        }

        return $retired->map(fn (FieldDefinition $f) => [
            'key' => $f->field_key,
            'label' => self::label($f->label_bn, $f->label_en, app()->getLocale()),
            'value' => self::displayValue($f, $values[$f->field_key]),
        ])->values()->all();
    }

    /** A stored value as text, with "(বাদ দেওয়া বিকল্প)" for a retired option. */
    public static function displayValue(FieldDefinition $field, mixed $value): string
    {
        if (! array_key_exists($field->data_type, self::WIDGETS)) {
            return is_scalar($value) ? (string) $value : '';
        }

        $text = CustomFields::display($field, $value);

        if (in_array($field->data_type, ['select', 'multi_select'], true)) {
            $retired = collect($field->optionRows())->filter(fn ($o) => ! empty($o['retired']))->pluck('key')->map(fn ($k) => (string) $k)->all();
            $held = array_map('strval', (array) $value);

            if (array_intersect($held, $retired) !== []) {
                $text .= ' '.__('forms.option_retired');
            }
        }

        return $text;
    }

    /** "f-<16 hex>": changes when anything the schema is made from changes. @param list<string> $modulesOn */
    public static function etag(string $entity, ?string $type, string $businessType, array $modulesOn, string $locale): string
    {
        sort($modulesOn);

        return 'f-'.substr(hash('sha256', implode('|', [
            FormSettings::get('schema_version'), FieldsVersion::current(), $entity, $type ?? '*', $businessType, implode(',', $modulesOn), $locale,
        ])), 0, 16);
    }

    /**
     * @param  Collection<string, FieldDefinition>  $definitions
     * @return array<string, mixed>
     */
    private static function build(Collection $definitions, string $entity, ?string $type, ?EntityType $entityType, string $locale, ?string $etag): array
    {
        $fields = $definitions->filter(fn ($f) => $f instanceof FieldDefinition)
            ->sortBy([['sort', 'asc'], ['field_key', 'asc']])
            ->keyBy('field_key')
            ->all();

        $moreAfter = max(0, (int) FormSettings::get('more_after'));
        $optional = 0;
        $out = [];

        foreach ($fields as $field) {
            $row = self::field($field, $fields, $locale);

            // Required, computed and conditional (visible_if) fields stay in the main part
            // and do not count: a conditional field shows only with its trigger, so pairs
            // like lease from / lease to never split (decision, batch 8).
            if ($row['required'] || $row['read_only'] || $row['visible_if'] !== null) {
                $row['group'] = 'main';
            } else {
                $optional++;
                $row['group'] = $optional <= $moreAfter ? 'main' : 'more';
            }

            $out[] = $row;
        }

        return [
            'entity' => $entity,
            'type_key' => $type,
            'type' => $entityType ? [
                'key' => $entityType->type_key,
                'name_bn' => $entityType->name_bn,
                'name_en' => $entityType->name_en,
                'name' => self::label($entityType->name_bn, $entityType->name_en, $locale),
                'module' => $entityType->module_key,
            ] : null,
            'fields_version' => FieldsVersion::current(),
            'schema_version' => (int) FormSettings::get('schema_version'),
            'locale' => $locale,
            'more_after' => $moreAfter,
            'draft_days' => (int) FormSettings::get('draft_days'),
            'etag' => $etag,
            'fields' => $out,
            'messages' => self::messages(),
        ];
    }

    /**
     * One field as the builder receives it.
     *
     * @param  array<string, FieldDefinition>  $fields
     * @return array<string, mixed>
     */
    public static function field(FieldDefinition $field, array $fields, string $locale): array
    {
        $known = array_key_exists($field->data_type, self::WIDGETS);
        $widget = self::WIDGETS[$field->data_type] ?? ['app' => 'text_readonly', 'web' => 'readonly'];
        $options = null;
        $units = null;

        if (in_array($field->data_type, FieldDefinition::OPTION_TYPES, true)) {
            $options = array_map(fn (array $row) => [
                'value' => (string) $row['key'],
                'label_bn' => (string) ($row['label_bn'] ?? $row['key']),
                'label_en' => (string) ($row['label_en'] ?? $row['key']),
                'label' => self::label($row['label_bn'] ?? null, $row['label_en'] ?? null, $locale) ?: (string) $row['key'],
                'retired' => ! empty($row['retired']),
            ], $field->optionRows());

            $active = count(array_filter($options, fn ($o) => ! $o['retired']));

            if ($field->data_type === 'select') {
                $widget['app'] = $active <= (int) FormSettings::get('chips_max') ? 'chips' : 'bottom_sheet';
            }
        }

        if ($field->data_type === 'unit') {
            $units = [];
            foreach (CustomFields::unitOptions((string) $field->rule('dimension', '')) as $value => $label) {
                $units[] = ['value' => (string) $value, 'label' => (string) $label];
            }
        }

        $rules = array_intersect_key((array) $field->rules, array_flip(self::RULE_KEYS));

        if (isset($rules['visible_if']) && ! is_array($rules['visible_if'])) {
            unset($rules['visible_if']);
        }

        return [
            'key' => $field->field_key,
            'label_bn' => (string) $field->label_bn,
            'label_en' => (string) $field->label_en,
            'label' => self::label($field->label_bn, $field->label_en, $locale),
            'help_bn' => $field->help_bn,
            'help_en' => $field->help_en,
            'help' => self::label($field->help_bn, $field->help_en, $locale) ?: null,
            'data_type' => $field->data_type,
            'known' => $known,
            'widget' => $widget,
            'required' => $field->isRequired() && ! $field->isSystem(),
            'read_only' => $field->isSystem() || ! $known,
            'sort' => (int) $field->sort,
            'group' => 'main',
            'scope' => $field->type_key === FieldDefinition::ALL_TYPES ? 'entity' : 'type',
            'module' => $field->module_key,
            'decimals' => in_array($field->data_type, FieldDefinition::NUMBER_TYPES, true) ? $field->decimals() : null,
            'max_length' => in_array($field->data_type, ['text', 'long_text'], true) ? $field->maxLength() : null,
            'unit' => $field->data_type === 'number' && $field->rule('unit') ? (string) $field->rule('unit') : null,
            'default' => $field->rule('default'),
            'visible_if' => $rules['visible_if'] ?? null,
            'rules' => $rules,
            'options' => $options,
            'units' => $units,
            'checks' => FormRules::checks($field, $fields),
            'version' => (int) $field->version,
        ];
    }

    /**
     * The texts the builder shows, in both languages, under their SRS keys:
     * core.registry.form.* (MSG-M31.07-01 to -07, -10) and the
     * core.validation.* keys the checks name (BR-M31.07-02, MSG-M31.07-08/-09).
     * Placeholders are {field}, {value}, {date} and {fields}; the client fills them.
     *
     * @return array<string, array{bn: string, en: string}>
     */
    public static function messages(): array
    {
        $out = [];

        foreach (['client_messages' => 'core.registry.form.', 'checks' => 'core.validation.'] as $group => $prefix) {
            $bn = (array) trans('forms.'.$group, [], 'bn');
            $en = (array) trans('forms.'.$group, [], 'en');

            foreach ($bn as $key => $text) {
                $out[$prefix.$key] = ['bn' => (string) $text, 'en' => (string) ($en[$key] ?? $text)];
            }
        }

        return $out;
    }

    /** The label in the language, else the other one (FR-M31.07-R05). */
    public static function label(?string $bn, ?string $en, string $locale): string
    {
        $bn = trim((string) $bn);
        $en = trim((string) $en);

        return $locale === 'en' ? ($en !== '' ? $en : $bn) : ($bn !== '' ? $bn : $en);
    }

    /** The active type, null for an entity's "*" fields, false when unknown or retired. */
    private static function entityType(string $entity, ?string $type): EntityType|false|null
    {
        if (! in_array($entity, EntityType::ENTITIES, true)) {
            return false;
        }

        if ($type === null) {
            return null;
        }

        try {
            return EntityType::query()->platform()->active()->where('entity', $entity)->where('type_key', $type)->first() ?? false;
        } catch (QueryException) {
            return false;
        }
    }

    private static function locale(?string $locale): string
    {
        $locale ??= app()->getLocale();

        return $locale === 'en' ? 'en' : 'bn';
    }

    /** @return array<string, mixed> */
    private static function cached(string $etag, \Closure $build): array
    {
        $seconds = (int) FormSettings::get('cache_seconds');

        if ($seconds <= 0) {
            return $build();
        }

        try {
            return Cache::remember('forms.schema.'.$etag, $seconds, $build);
        } catch (Throwable) {
            return $build();
        }
    }
}
