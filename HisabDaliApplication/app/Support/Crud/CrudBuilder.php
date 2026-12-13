<?php

namespace App\Support\Crud;

use InvalidArgumentException;

/**
 * Turns one module definition (crud/<name>.php) into the files of a full
 * CRUD: model, migration, form request with validation, controller, routes,
 * Blade views in Bangla and English, language files and a feature test.
 *
 * Each file is made from a stub in stubs/crud/. Placeholders look like
 * [[ name ]] so they never clash with Blade's {{ }}. Change a stub to change
 * every module made after that.
 *
 * Every module belongs to one area, set by 'area' in the definition:
 * "panel" (the business owner's panel, the default) or "admin" (the
 * HisabDali admin panel). The area decides the folders, the namespace, the
 * URL prefix, the route names and the layout, as listed in FOLDER_STRUCTURE.md.
 *
 * Plain PHP only, no Laravel calls, so it can be tested and run on its own.
 * The artisan command App\Console\Commands\MakeCrud writes the files.
 */
class CrudBuilder
{
    /** Areas a module can belong to. */
    public const AREAS = ['panel', 'admin'];

    /** @var array<string, FieldType> */
    private array $fields = [];

    public function __construct(
        private readonly array $definition,
        private readonly string $stubPath,
        private readonly string $definitionName,
    ) {
        foreach (['model', 'table', 'route', 'module', 'fields', 'labels', 'examples'] as $key) {
            if (empty($definition[$key])) {
                throw new InvalidArgumentException("The definition needs '{$key}'.");
            }
        }

        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $definition['model'])) {
            throw new InvalidArgumentException("'model' must be a class name such as Unit.");
        }

        foreach (['table', 'route'] as $key) {
            if (! preg_match('/^[a-z][a-z0-9_]*$/', $definition[$key])) {
                throw new InvalidArgumentException("'{$key}' must use lower-case letters, digits and _ only.");
            }
        }

        if (! in_array($definition['area'] ?? 'panel', self::AREAS, true)) {
            throw new InvalidArgumentException("'area' must be one of: ".implode(', ', self::AREAS).'.');
        }

        foreach ($definition['fields'] as $name => $spec) {
            $this->fields[$name] = new FieldType($name, $spec);
        }

        foreach (['bn', 'en'] as $locale) {
            foreach (array_keys($this->fields) as $name) {
                if (! isset($definition['labels'][$locale]['fields'][$name])) {
                    throw new InvalidArgumentException("Label missing: labels.{$locale}.fields.{$name}");
                }
            }

            foreach ($this->fields as $name => $field) {
                if (! empty($field->spec['help']) && ! isset($definition['labels'][$locale]['help'][$name])) {
                    throw new InvalidArgumentException("Help text missing: labels.{$locale}.help.{$name}");
                }

                if ($field->type() === 'select') {
                    foreach ($field->spec['options'] as $option) {
                        if (! isset($definition['labels'][$locale]['options'][$name][$option])) {
                            throw new InvalidArgumentException("Label missing: labels.{$locale}.options.{$name}.{$option}");
                        }
                    }
                }
            }
        }

        if (count($definition['examples']) < 2) {
            throw new InvalidArgumentException("'examples' needs two valid records, used by the generated test.");
        }

        if ($this->searchFields() === []) {
            throw new InvalidArgumentException('Mark at least one text field as searchable.');
        }
    }

    /**
     * Every file to write, relative to the application folder.
     *
     * @return array<string, string> path => content
     */
    public function files(string $timestamp): array
    {
        $d = $this->definition;
        $route = $d['route'];
        $model = $d['model'];
        $area = $this->area();
        $Area = ucfirst($area);

        return [
            "app/Models/{$model}.php" => $this->render('model'),
            "database/migrations/{$timestamp}_create_{$d['table']}_table.php" => $this->render('migration'),
            "app/Http/Requests/{$Area}/{$model}Request.php" => $this->render('request'),
            "app/Http/Controllers/{$Area}/{$model}Controller.php" => $this->render('controller'),
            "routes/{$area}/{$route}.php" => $this->render('routes'),
            "resources/views/{$area}/{$route}/index.blade.php" => $this->render('view-index'),
            "resources/views/{$area}/{$route}/_form.blade.php" => $this->render('view-form'),
            "resources/views/{$area}/{$route}/create.blade.php" => $this->render('view-create'),
            "resources/views/{$area}/{$route}/edit.blade.php" => $this->render('view-edit'),
            "resources/views/{$area}/{$route}/show.blade.php" => $this->render('view-show'),
            "lang/bn/{$route}.php" => $this->render('lang', ['lang_array' => $this->langArray('bn'), 'locale_name' => 'Bangla']),
            "lang/en/{$route}.php" => $this->render('lang', ['lang_array' => $this->langArray('en'), 'locale_name' => 'English']),
            "tests/Feature/{$Area}/{$model}CrudTest.php" => $this->render('test'),
        ];
    }

    /** "panel" or "admin". */
    public function area(): string
    {
        return $this->definition['area'] ?? 'panel';
    }

    /** The migration's file name ends like this; used to avoid making a second migration for the same table. */
    public function migrationSuffix(): string
    {
        return "_create_{$this->definition['table']}_table.php";
    }

    private function render(string $stub, array $extra = []): string
    {
        $file = rtrim($this->stubPath, '/')."/{$stub}.stub";

        if (! is_file($file)) {
            throw new InvalidArgumentException("Stub not found: {$file}");
        }

        $values = $extra + $this->placeholders();
        $content = (string) file_get_contents($file);

        $content = preg_replace_callback('/\[\[ ([a-zA-Z_]+) \]\]/', function (array $m) use ($values, $stub) {
            if (! array_key_exists($m[1], $values)) {
                throw new InvalidArgumentException("Stub {$stub} uses unknown placeholder [[ {$m[1]} ]]");
            }

            return $values[$m[1]];
        }, $content);

        return $content;
    }

    private function placeholders(): array
    {
        $d = $this->definition;
        $var = lcfirst($d['model']);
        $vars = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $d['route']))));

        if ($vars === $var) {
            $vars .= 'List';
        }

        $fields = $this->fields;
        $byGroup = fn (string $group) => array_keys(array_filter($fields, fn (FieldType $f) => $f->inputGroup() === $group));
        $listed = array_filter($fields, fn (FieldType $f) => $f->listed());
        $searchField = $this->searchFields()[0];

        return [
            'Model' => $d['model'],
            'table' => $d['table'],
            'route' => $d['route'],
            'area' => $this->area(),
            'Area' => ucfirst($this->area()),
            'route_name' => $this->area().'.'.$d['route'],
            'view' => $this->area().'.'.$d['route'],
            'lang' => $d['route'],
            'var' => $var,
            'vars' => $vars,
            'module' => $d['module'],
            'title_en' => $d['labels']['en']['title'],
            'definition' => $this->definitionName,
            'per_page' => (string) (int) ($d['per_page'] ?? 20),
            'fillable' => FieldType::phpList(array_keys($fields)),
            'defaults' => $this->phpArray($this->defaults(), 1),
            'casts' => $this->phpArray(array_filter(array_map(fn (FieldType $f) => $f->castSource(), $fields)), 2),
            'searchable_list' => implode(', ', $this->searchFields()),
            'search_where' => $this->searchWhere(),
            'columns' => implode("\n", array_map(fn (FieldType $f) => '            '.$f->columnSource(), $fields)),
            'checks' => $this->checks(),
            'numeric_fields' => FieldType::phpList($byGroup('numeric')),
            'mobile_fields' => FieldType::phpList($byGroup('mobile')),
            'text_fields' => FieldType::phpList($byGroup('text')),
            'boolean_merge' => $this->booleanMerge(),
            'rules' => $this->rules($var),
            'attributes' => implode("\n", array_map(fn ($n) => "            '{$n}' => __('{$d['route']}.fields.{$n}'),", array_keys($fields))),
            'order_by' => $this->orderBy(),
            'th' => implode("\n", array_map(
                fn (FieldType $f) => "                        <th>{{ __('{$d['route']}.fields.{$f->field}') }}</th>",
                $listed,
            )),
            'td' => implode("\n", array_map(
                fn (FieldType $f) => '                            <td>'.$f->displaySource($var, $d['route']).'</td>',
                $listed,
            )),
            'inputs' => implode("\n", array_map(fn (FieldType $f) => '    '.$f->inputSource($var, $d['route']), $fields)),
            'details' => implode("\n", array_map(
                fn (FieldType $f) => "        <dt class=\"font-medium text-gray-600\">{{ __('{$d['route']}.fields.{$f->field}') }}</dt>\n        <dd>".$f->displaySource($var, $d['route']).'</dd>',
                $fields,
            )),
            'example_first' => $this->phpArray($d['examples'][0], 1),
            'example_second' => $this->phpArray($d['examples'][1], 1),
            'required_fields' => FieldType::phpList(array_keys(array_filter($fields, fn (FieldType $f) => $f->required()))),
            'unique_fields' => FieldType::phpList(array_keys(array_filter($fields, fn (FieldType $f) => $f->unique()))),
            'locked_fields' => FieldType::phpList(array_keys(array_filter($fields, fn (FieldType $f) => ! $f->editable()))),
            'search_field' => $searchField,
            'first_label_bn' => var_export($d['labels']['bn']['fields'][array_key_first($fields)], true),
            'first_label_en' => var_export($d['labels']['en']['fields'][array_key_first($fields)], true),
        ];
    }

    /** @return list<string> */
    private function searchFields(): array
    {
        return array_keys(array_filter($this->fields, fn (FieldType $f) => $f->searchable() && $f->inputGroup() === 'text'));
    }

    private function searchWhere(): string
    {
        $lines = [];

        foreach ($this->searchFields() as $i => $name) {
            $method = $i === 0 ? 'whereRaw' : 'orWhereRaw';
            $lines[] = "            \$q->{$method}('lower(\"{$name}\") like ?', [\$like]);";
        }

        return implode("\n", $lines);
    }

    private function defaults(): array
    {
        $defaults = [];

        foreach ($this->fields as $name => $field) {
            if (array_key_exists('default', $field->spec)) {
                $defaults[$name] = $field->spec['default'];
            } elseif ($field->type() === 'boolean') {
                $defaults[$name] = false;
            }
        }

        return $defaults;
    }

    /** CHECK constraints in PostgreSQL for select fields, so the database refuses a value outside the list too. */
    private function checks(): string
    {
        $lines = [];

        foreach ($this->fields as $name => $field) {
            if ($field->type() === 'select') {
                // Option keys are checked by FieldType: lower-case letters, digits and _ only.
                $list = implode(', ', array_map(fn ($o) => "'{$o}'", $field->spec['options']));
                $null = $field->required() ? '' : "{$name} IS NULL OR ";
                $table = $this->definition['table'];
                $lines[] = "        DB::statement(\"ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$name}_check CHECK ({$null}{$name} IN ({$list}))\");";
            }
        }

        if ($lines === []) {
            return '';
        }

        return "\n        // Same list as the form's rule (Rule::in), kept in the database as well.\n        if (DB::getDriverName() === 'pgsql') {\n"
            .implode("\n", array_map(fn ($l) => '    '.$l, $lines))."\n        }";
    }

    private function booleanMerge(): string
    {
        $names = array_keys(array_filter($this->fields, fn (FieldType $f) => $f->type() === 'boolean'));

        if ($names === []) {
            return '';
        }

        $pairs = implode(', ', array_map(fn ($n) => "'{$n}' => \$this->boolean('{$n}')", $names));

        return "\n        // An unticked box sends nothing; read it as false.\n        \$this->merge([{$pairs}]);";
    }

    private function rules(string $var): string
    {
        $lines = [];

        foreach ($this->fields as $name => $field) {
            $rule = '['.($field->type() === 'boolean' ? "'required'" : ($field->required() ? "'required'" : "'nullable'")).', '.$field->ruleSource();

            if ($field->unique()) {
                $rule .= ", Rule::unique('{$this->definition['table']}', '{$name}')->ignore(\$this->route('{$var}'))";
            }

            $rule .= ']';

            if (! $field->editable()) {
                $rule = "\$this->creating() ? {$rule} : ['exclude']";
            }

            $lines[] = "            '{$name}' => {$rule},";
        }

        return implode("\n", $lines);
    }

    private function orderBy(): string
    {
        $order = $this->definition['order_by'] ?? ['created_at' => 'desc'];
        $lines = [];

        foreach ($order as $column => $direction) {
            if (! preg_match('/^[a-z][a-z0-9_]*$/', $column) || ! in_array($direction, ['asc', 'desc'], true)) {
                throw new InvalidArgumentException("order_by: bad entry {$column} => {$direction}");
            }

            $lines[] = "            ->orderBy('{$column}', '{$direction}')";
        }

        return implode("\n", $lines);
    }

    private function langArray(string $locale): string
    {
        $labels = $this->definition['labels'][$locale];

        return $this->phpArray($labels, 0);
    }

    /** A readable PHP array literal with short syntax. */
    private function phpArray(array $value, int $level): string
    {
        if ($value === []) {
            return '[]';
        }

        $pad = str_repeat('    ', $level + 1);
        $end = str_repeat('    ', $level);
        $isList = array_is_list($value);
        $lines = [];

        foreach ($value as $k => $v) {
            $item = is_array($v) ? $this->phpArray($v, $level + 1) : var_export($v, true);
            $item = $item === 'NULL' ? 'null' : $item;
            $lines[] = $pad.($isList ? '' : var_export($k, true).' => ').$item.',';
        }

        return "[\n".implode("\n", $lines)."\n{$end}]";
    }
}
