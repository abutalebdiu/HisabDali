<?php

namespace App\Modules\Forms\Support;

use App\Models\FieldDefinition;
use App\Support\Fields\CustomFields;
use DateTimeInterface;
use Illuminate\Support\Facades\Validator;

/**
 * M31.07 One rule set for the server and the client (FR-M31.07-04,
 * BR-M31.07-02). Added by hand (batch 8).
 *
 * rules():  CustomFields::rules() (M31.06) plus the rule keys M31.07 adds:
 *           min_length, max_items, min_date / max_date ("today" allowed), and
 *           min_field / max_field for numbers and dates with their own messages
 *           (MSG-M31.07-08 / -09). Use it in place of CustomFields::rules() in a
 *           form request to get the full SRS set; the M31.06 rules are unchanged.
 * validate(): the same rules outside a form request (the JSON validate
 *           endpoint, sync writers): errors by field key, UNKNOWN_FIELD apart,
 *           and the values to store (CustomFields::cast) when valid.
 * checks(): the client copy of the rules for one field, as a list the app and
 *           the web form apply while typing; every entry names its message key
 *           (core.validation.*). The server always validates again and decides.
 */
final class FormRules
{
    /**
     * @param  iterable<FieldDefinition>  $definitions
     * @param  array<string, mixed>  $existing
     * @return array<string, list<mixed>>
     */
    public static function rules(iterable $definitions, string $prefix = 'attributes', array $existing = [], ?DateTimeInterface $recordCreatedAt = null): array
    {
        $fields = self::keyed($definitions);
        $rules = CustomFields::rules($fields, $prefix, $existing, $recordCreatedAt);
        $name = fn (string $key) => $prefix === '' ? $key : $prefix.'.'.$key;

        foreach ($fields as $key => $field) {
            $k = $name($key);

            if ($field->isSystem() || ! isset($rules[$k])) {
                continue;
            }

            switch ($field->data_type) {
                case 'text':
                case 'long_text':
                    if (is_numeric($field->rule('min_length')) && (int) $field->rule('min_length') > 0) {
                        $rules[$k][] = 'min:'.(int) $field->rule('min_length');
                    }
                    break;

                case 'multi_select':
                    if (is_numeric($field->rule('max_items')) && (int) $field->rule('max_items') > 0) {
                        $rules[$k] = array_values(array_filter($rules[$k], fn ($r) => ! (is_string($r) && str_starts_with($r, 'max:'))));
                        $rules[$k][] = 'max:'.(int) $field->rule('max_items');
                    }
                    break;

                case 'date':
                    // Field-to-field limits get the SRS messages: drop the M31.06 *_or_equal:<field> rules, add our own.
                    $rules[$k] = array_values(array_filter($rules[$k], fn ($r) => ! (is_string($r) && preg_match('/^(after|before)_or_equal:(?!\d{4}-\d{2}-\d{2}$)/', $r) === 1)));

                    foreach (['min_date' => 'after_or_equal', 'max_date' => 'before_or_equal'] as $ruleKey => $laravel) {
                        $limit = $field->rule($ruleKey);

                        if ($limit === 'today') {
                            $rules[$k][] = $laravel.':today';
                        } elseif (is_string($limit) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $limit) === 1) {
                            $rules[$k][] = $laravel.':'.$limit;
                        }
                    }

                    array_push($rules[$k], ...self::compare($field, $fields, $name, 'date'));
                    break;

                case 'number':
                case 'integer':
                    array_push($rules[$k], ...self::compare($field, $fields, $name, 'number'));
                    break;
            }
        }

        return $rules;
    }

    /**
     * Validate a JSONB value outside a form request.
     *
     * @param  iterable<FieldDefinition>  $definitions
     * @param  array<string, mixed>  $core  core columns the visible_if rules may name (ownership, party_id ...)
     * @param  array<string, mixed>  $existing  what the record holds now (editing)
     * @return array{valid: bool, errors: array<string, string>, unknown: list<string>, attributes: ?array<string, mixed>}
     */
    public static function validate(iterable $definitions, mixed $attributes, array $core = [], array $existing = [], ?DateTimeInterface $recordCreatedAt = null): array
    {
        $fields = self::keyed($definitions);
        $input = CustomFields::normalize($fields, $attributes);
        $data = array_diff_key($core, ['attributes' => true]) + ['attributes' => $input];

        $validator = Validator::make($data, self::rules($fields, 'attributes', $existing, $recordCreatedAt), [], CustomFields::attributes($fields));

        if ($validator->fails()) {
            $errors = [];
            $known = array_unique([...array_keys($fields), ...array_keys($existing)]);
            $unknown = is_array($input) ? array_values(array_diff(array_map('strval', array_keys($input)), $known)) : [];

            foreach ($validator->errors()->messages() as $path => $messages) {
                if ($path === 'attributes') {
                    if ($unknown === []) {
                        $errors['_'] = $messages[0];
                    }

                    continue;
                }

                $key = explode('.', substr($path, strlen('attributes.')))[0];
                $errors[$key] ??= $messages[0];
            }

            return ['valid' => false, 'errors' => $errors, 'unknown' => $unknown, 'attributes' => null];
        }

        return ['valid' => true, 'errors' => [], 'unknown' => [], 'attributes' => CustomFields::cast($fields, $validator->validated()['attributes'] ?? [], $existing)];
    }

    /**
     * The client copy of one field's rules (BR-M31.07-02).
     *
     * @param  array<string, FieldDefinition>  $fields  the whole form, for min_field / max_field labels
     * @return list<array<string, mixed>>
     */
    public static function checks(FieldDefinition $field, array $fields = []): array
    {
        if ($field->isSystem()) {
            return [];
        }

        $out = [];
        $add = function (string $rule, string $message, array $extra = []) use (&$out): void {
            $out[] = ['rule' => $rule] + $extra + ['message' => 'core.validation.'.$message];
        };

        if ($field->isRequired()) {
            $from = $field->rule('required_from');
            $add('required', 'required', is_string($from) && $from !== '' ? ['for_records_from' => $from] : []);
        }

        switch ($field->data_type) {
            case 'text':
            case 'long_text':
                if (is_numeric($field->rule('min_length'))) {
                    $add('min_length', 'min_length', ['value' => (int) $field->rule('min_length')]);
                }
                $add('max_length', 'max_length', ['value' => $field->maxLength()]);
                if (is_string($field->rule('pattern')) && $field->rule('pattern') !== '') {
                    $add('pattern', 'pattern', ['value' => $field->rule('pattern')]);
                }
                break;

            case 'number':
            case 'integer':
            case 'unit':
                $field->data_type === 'integer'
                    ? $add('integer', 'decimals', ['value' => 0])
                    : $add('decimals', 'decimals', ['value' => $field->decimals()]);
                if (is_numeric($field->rule('min'))) {
                    $add('min', 'min', ['value' => $field->rule('min') + 0]);
                }
                if (is_numeric($field->rule('max'))) {
                    $add('max', 'max', ['value' => $field->rule('max') + 0]);
                }
                if ($field->data_type === 'unit') {
                    $add('unit_in', 'exists', ['dimension' => (string) $field->rule('dimension', ''), 'values' => array_keys(CustomFields::unitOptions((string) $field->rule('dimension', '')))]);
                }
                break;

            case 'date':
                $add('date', 'date', ['format' => 'YYYY-MM-DD']);
                foreach (['min_date' => 'min', 'max_date' => 'max'] as $ruleKey => $legacy) {
                    $limit = $field->rule($ruleKey) ?? $field->rule($legacy);
                    if ($limit === 'today' || (is_string($limit) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $limit) === 1)) {
                        $add($ruleKey, $ruleKey === 'max_date' && $limit === 'today' ? 'date_future' : ($ruleKey === 'min_date' ? 'min' : 'max'), ['value' => $limit]);
                    }
                }
                break;

            case 'select':
                $add('in', 'exists', ['values' => array_keys($field->options())]);
                break;

            case 'multi_select':
                $add('in', 'exists', ['values' => array_keys($field->options())]);
                if (is_numeric($field->rule('max_items'))) {
                    $add('max_items', 'max', ['value' => (int) $field->rule('max_items')]);
                }
                break;
        }

        if (in_array($field->data_type, ['date', 'number', 'integer'], true)) {
            foreach (['min_field' => 'not_before_field', 'max_field' => 'not_after_field'] as $ruleKey => $message) {
                $other = $field->rule($ruleKey);

                if (is_string($other) && isset($fields[$other])) {
                    $add($ruleKey, $message, ['field' => $other, 'field_label_bn' => $fields[$other]->label_bn, 'field_label_en' => $fields[$other]->label_en]);
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, FieldDefinition>  $fields
     * @return list<FieldCompareRule>
     */
    private static function compare(FieldDefinition $field, array $fields, \Closure $name, string $kind): array
    {
        $out = [];

        foreach (['min_field' => 'min', 'max_field' => 'max'] as $ruleKey => $direction) {
            $other = $field->rule($ruleKey);

            if (is_string($other) && isset($fields[$other]) && $other !== $field->field_key) {
                $out[] = new FieldCompareRule($name($other), $fields[$other]->label(), $direction, $kind);
            }
        }

        return $out;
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
}
