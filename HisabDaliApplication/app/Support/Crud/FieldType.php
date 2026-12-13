<?php

namespace App\Support\Crud;

use InvalidArgumentException;

/**
 * The field kinds the CRUD generator knows. Each kind decides four things:
 * the validation rule (from App\Support\FieldRules), the database column,
 * how typed input is cleaned before validation (Bangla digits, mobile
 * numbers, text) and which Blade input is drawn.
 *
 * This class has no Laravel dependency on purpose, so the generator can be
 * tested and run on its own.
 */
class FieldType
{
    public const TYPES = [
        'text', 'name', 'code', 'longtext', 'email', 'mobile',
        'money', 'money_or_zero', 'quantity', 'rate', 'percent', 'integer',
        'date', 'plan_date', 'select', 'boolean',
        'relation', 'checkboxes',
    ];

    public function __construct(public readonly string $field, public readonly array $spec)
    {
        $type = $spec['type'] ?? null;

        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Field '{$field}': unknown type '".(string) $type."'. Known types: ".implode(', ', self::TYPES));
        }

        if ($type === 'relation') {
            // A link to another record, for example a staff member's role (role_id).
            // The related model gives the choices with a static options() method
            // (id => label, already limited to what this user may pick) and
            // shows itself with optionLabel().
            if (empty($spec['model']) || ! preg_match('/^[A-Z][A-Za-z0-9]*$/', $spec['model'])) {
                throw new InvalidArgumentException("Field '{$field}': a relation field needs 'model', a class name such as Role.");
            }

            if (empty($spec['table']) || ! preg_match('/^[a-z][a-z0-9_]*$/', $spec['table'])) {
                throw new InvalidArgumentException("Field '{$field}': a relation field needs 'table', the related table.");
            }

            if (! str_ends_with($field, '_id')) {
                throw new InvalidArgumentException("Field '{$field}': a relation field name ends with _id, for example role_id.");
            }
        }

        if ($type === 'select' || $type === 'checkboxes') {
            if (empty($spec['options']) || ! array_is_list($spec['options'])) {
                throw new InvalidArgumentException("Field '{$field}': a {$type} field needs 'options', a list of keys.");
            }

            foreach ($spec['options'] as $option) {
                if (! is_string($option) || ! preg_match('/^[a-z0-9_]+$/', $option)) {
                    throw new InvalidArgumentException("Field '{$field}': option keys use lower-case letters, digits and _ only.");
                }
            }
        }

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $field)) {
            throw new InvalidArgumentException("Field '{$field}': use lower-case letters, digits and _ only.");
        }
    }

    public function type(): string
    {
        return $this->spec['type'];
    }

    public function max(int $default): int
    {
        return (int) ($this->spec['max'] ?? $default);
    }

    public function required(): bool
    {
        // A tick box is never "required": unticked means false.
        return $this->type() !== 'boolean' && (bool) ($this->spec['required'] ?? false);
    }

    public function unique(): bool
    {
        return (bool) ($this->spec['unique'] ?? false);
    }

    /** False means the value is set when the record is made and can never be changed (for example a stable key). */
    public function editable(): bool
    {
        return (bool) ($this->spec['editable'] ?? true);
    }

    public function searchable(): bool
    {
        return (bool) ($this->spec['searchable'] ?? false);
    }

    public function listed(): bool
    {
        return (bool) ($this->spec['list'] ?? true);
    }

    /**
     * False means the field is not on the add and edit forms: the controller
     * sets it (for example a status changed by its own buttons). It still has a
     * column, a list cell and a line on the details page.
     */
    public function onForm(): bool
    {
        return (bool) ($this->spec['form'] ?? true);
    }

    /** For a relation field: the full class of the related model (set by CrudBuilder; App\\Models by default). */
    public function modelClass(): string
    {
        return $this->spec['class'] ?? 'App\\Models\\'.$this->spec['model'];
    }

    /** For a relation field: the method name on the model, role_id => role. */
    public function relationName(): string
    {
        return substr($this->field, 0, -3);
    }

    /** Which input-cleaning group the field belongs to: numeric, mobile, text or none. */
    public function inputGroup(): string
    {
        return match ($this->type()) {
            'money', 'money_or_zero', 'quantity', 'rate', 'percent', 'integer' => 'numeric',
            'mobile' => 'mobile',
            'text', 'name', 'code', 'longtext', 'email' => 'text',
            default => 'none',
        };
    }

    public function isNumber(): bool
    {
        return $this->inputGroup() === 'numeric';
    }

    /** PHP source of the rule list after "required"/"nullable", for the generated FormRequest. */
    public function ruleSource(): string
    {
        return match ($this->type()) {
            'text' => '...FieldRules::shortText('.$this->max(255).')',
            'name' => '...FieldRules::personName()',
            'code' => "'string', 'max:".$this->max(20)."', 'regex:/^[a-z][a-z0-9_]*$/'",
            'longtext' => '...FieldRules::longText('.$this->max(2000).')',
            'email' => '...FieldRules::email()',
            'mobile' => '...FieldRules::mobile()',
            'money' => '...FieldRules::money()',
            'money_or_zero' => '...FieldRules::moneyOrZero()',
            'quantity' => '...FieldRules::quantity()',
            'rate' => '...FieldRules::rate()',
            'percent' => '...FieldRules::percent()',
            'integer' => '...FieldRules::count('.(int) ($this->spec['min'] ?? 0).', '.(int) ($this->spec['max'] ?? 2147483647).')',
            'date' => '...FieldRules::businessDate()',
            'plan_date' => '...FieldRules::planDate()',
            'select' => '...FieldRules::oneOf('.self::phpList($this->spec['options']).')',
            'boolean' => "'boolean'",
            'relation' => "Rule::in(array_map('strval', array_keys(\\{$this->modelClass()}::options())))",
            'checkboxes' => "'array'".($this->required() ? ", 'min:1'" : ''),
        };
    }

    /** Rule for each ticked value of a checkboxes field, or null. */
    public function itemRuleSource(): ?string
    {
        return $this->type() === 'checkboxes'
            ? "['string', ...FieldRules::oneOf(".self::phpList($this->spec['options']).')]'
            : null;
    }

    /** PHP source of the migration column (SRS Part 1 D-9 for number sizes). */
    public function columnSource(): string
    {
        $f = $this->field;
        $col = match ($this->type()) {
            'text', 'code' => "\$table->string('{$f}', ".$this->max($this->type() === 'code' ? 20 : 255).')',
            'name' => "\$table->string('{$f}', 100)",
            'longtext' => "\$table->text('{$f}')",
            'email' => "\$table->string('{$f}', 255)",
            'mobile' => "\$table->string('{$f}', 20)",
            'money', 'money_or_zero' => "\$table->decimal('{$f}', 14, 2)",
            'quantity' => "\$table->decimal('{$f}', 14, 3)",
            'rate' => "\$table->decimal('{$f}', 14, 4)",
            'percent' => "\$table->decimal('{$f}', 5, 2)",
            'integer' => ((int) ($this->spec['max'] ?? 2147483647)) <= 32767 ? "\$table->smallInteger('{$f}')" : "\$table->integer('{$f}')",
            'date', 'plan_date' => "\$table->date('{$f}')",
            'select' => "\$table->string('{$f}', 20)",
            'boolean' => "\$table->boolean('{$f}')",
            'relation' => "\$table->foreignUuid('{$f}')",
            // jsonb, so the database can compare and index it (SRS Part 1 uses JSONB).
            'checkboxes' => "\$table->jsonb('{$f}')",
        };

        if ($this->type() === 'boolean') {
            $col .= '->default('.(($this->spec['default'] ?? false) ? 'true' : 'false').')';
        } elseif (! $this->required()) {
            $col .= '->nullable()';
        } elseif (array_key_exists('default', $this->spec)) {
            $col .= '->default('.var_export($this->spec['default'], true).')';
        }

        if ($this->unique()) {
            $col .= '->unique()';
        }

        if ($this->type() === 'relation') {
            // A linked record cannot be deleted while this one points to it.
            $col .= "->constrained('{$this->spec['table']}')->restrictOnDelete()";
        }

        return $col.';';
    }

    /** Model cast, or null when the value stays a string. */
    public function castSource(): ?string
    {
        return match ($this->type()) {
            'boolean' => 'boolean',
            'integer' => 'integer',
            'money', 'money_or_zero', 'percent' => 'decimal:2',
            'quantity' => 'decimal:3',
            'rate' => 'decimal:4',
            'date', 'plan_date' => 'date:Y-m-d',
            'checkboxes' => 'array',
            default => null,
        };
    }

    /** Blade source of the input on the create/edit form. $var is the record variable name. */
    public function inputSource(string $var, string $langFile): string
    {
        $f = $this->field;
        $label = "__('{$langFile}.fields.{$f}')";
        $value = $this->type() === 'date' || $this->type() === 'plan_date'
            ? "\${$var}?->{$f}?->format('Y-m-d')"
            : "\${$var}?->{$f}";
        $req = $this->required() ? ' required' : '';
        $lock = $this->editable() ? '' : " :disabled=\"\${$var}?->exists ?? false\"";
        $help = isset($this->spec['help']) ? " :help=\"__('{$langFile}.help.{$f}')\"" : '';
        $common = "name=\"{$f}\" :label=\"{$label}\" :value=\"{$value}\"{$req}{$lock}{$help}";

        return match ($this->type()) {
            'longtext' => "<x-form.textarea {$common} maxlength=\"".$this->max(2000).'" />',
            'mobile' => "<x-form.mobile {$common} />",
            'money', 'money_or_zero', 'percent' => "<x-form.number {$common} :decimals=\"2\" />",
            'quantity' => "<x-form.number {$common} :decimals=\"3\" />",
            'rate' => "<x-form.number {$common} :decimals=\"4\" />",
            'integer' => "<x-form.number {$common} :decimals=\"0\" />",
            'date', 'plan_date' => "<x-form.date {$common} />",
            'select' => "<x-form.select {$common} :options=\"__('{$langFile}.options.{$f}')\" />",
            'relation' => "<x-form.select {$common} :options=\"\\{$this->modelClass()}::options()\" />",
            'checkboxes' => "<x-form.checkboxes name=\"{$f}\" :label=\"{$label}\" :value=\"\${$var}?->{$f}\" :options=\"__('{$langFile}.options.{$f}')\"{$req}{$help} />",
            'boolean' => "<x-form.checkbox name=\"{$f}\" :label=\"{$label}\" :checked=\"(bool) \${$var}?->{$f}\"{$help} />",
            'email' => "<x-form.text {$common} type=\"email\" maxlength=\"255\" />",
            'name' => "<x-form.text {$common} maxlength=\"100\" />",
            default => "<x-form.text {$common} maxlength=\"".$this->max($this->type() === 'code' ? 20 : 255).'" />',
        };
    }

    /** Blade source that prints the value in a list cell or on the details page. */
    public function displaySource(string $var, string $langFile): string
    {
        $f = $this->field;

        return match ($this->type()) {
            'select' => "{{ __('{$langFile}.options.{$f}.'.\${$var}->{$f}) }}",
            'relation' => "{{ \${$var}->".$this->relationName().'?->optionLabel() }}',
            'checkboxes' => "{{ collect(\${$var}->{$f} ?? [])->map(fn (\$v) => __('{$langFile}.options.{$f}.'.\$v))->join(', ') }}",
            'boolean' => "{{ \${$var}->{$f} ? __('ui.yes') : __('ui.no') }}",
            'money', 'money_or_zero', 'quantity', 'rate', 'percent', 'integer' => "{{ \\App\\Support\\Display::number(\${$var}->{$f}) }}",
            'date', 'plan_date' => "{{ \\App\\Support\\Display::date(\${$var}->{$f}) }}",
            'mobile' => "{{ \\App\\Support\\Display::number(\${$var}->{$f}) }}",
            default => "{{ \${$var}->{$f} }}",
        };
    }

    /** ['a', 'b'] as PHP source. */
    public static function phpList(array $items): string
    {
        return '['.implode(', ', array_map(fn ($v) => var_export($v, true), $items)).']';
    }
}
