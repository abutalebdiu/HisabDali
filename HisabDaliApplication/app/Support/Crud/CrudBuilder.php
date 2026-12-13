<?php

namespace App\Support\Crud;

use InvalidArgumentException;

/**
 * Turns one module definition (app/Modules/<Module>/crud/<name>.php) into the files of a full
 * CRUD: model, migration, form request with validation, controller, routes,
 * Blade views in Bangla and English, language files and a feature test.
 *
 * Each file is made from a stub in stubs/crud/. Placeholders look like
 * [[ name ]] so they never clash with Blade's {{ }}. Change a stub to change
 * every module made after that.
 *
 * Every file lands in the module's own folder, app/Modules/<Module>/
 * (Controllers, Requests, Models, Database/Migrations, routes, views, lang,
 * Tests), as listed in FOLDER_STRUCTURE.md. A model that several modules use
 * ('shared_model' => true) goes to app/Models and its migration to
 * database/migrations instead.
 *
 * Every module belongs to one area, set by 'area' in the definition:
 * "panel" (the business owner's panel, the default) or "admin" (the
 * HisabDali admin panel). The area decides the URL prefix, the route names,
 * the route folder and the layout.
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

    /** Module folder in app/Modules, for example Items. */
    private readonly string $folder;

    /**
     * @param  ?string  $folder  module folder in app/Modules; by default the route in StudlyCase (units → Units)
     * @param  ?string  $modulePath  absolute path of that folder, used to find related models of the same module
     */
    public function __construct(
        private readonly array $definition,
        private readonly string $stubPath,
        private readonly string $definitionName,
        ?string $folder = null,
        private readonly ?string $modulePath = null,
    ) {
        foreach (['model', 'table', 'route', 'module', 'fields', 'labels', 'examples'] as $key) {
            if (empty($definition[$key])) {
                throw new InvalidArgumentException("The definition needs '{$key}'.");
            }
        }

        $this->folder = $folder ?? str_replace(' ', '', ucwords(str_replace('_', ' ', (string) $definition['route'])));

        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $this->folder)) {
            throw new InvalidArgumentException("The module folder must be a class-style name such as Items, not '{$this->folder}'.");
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

        if (isset($definition['scope']) && $definition['scope'] !== 'business') {
            throw new InvalidArgumentException("'scope' can only be 'business' (records belong to one business).");
        }

        if (isset($definition['permission']) && ! preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $definition['permission'])) {
            throw new InvalidArgumentException("'permission' is a key without the action, for example core.business.member.");
        }

        foreach ($definition['fields'] as $name => $spec) {
            if (($spec['type'] ?? null) === 'relation' && isset($spec['model']) && is_string($spec['model'])) {
                $spec['class'] = $this->modelClass($spec['model']);
            }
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

                if (in_array($field->type(), ['select', 'checkboxes'], true)) {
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
        $base = $this->moduleDir();
        $shared = $this->sharedModel();

        return [
            ($shared ? 'app/Models' : "{$base}/Models")."/{$model}.php" => $this->render('model'),
            ($shared ? 'database/migrations' : "{$base}/Database/Migrations")."/{$timestamp}_create_{$d['table']}_table.php" => $this->render('migration'),
            "{$base}/Requests/{$model}Request.php" => $this->render('request'),
            "{$base}/Controllers/{$model}Controller.php" => $this->render('controller'),
            "{$base}/routes/{$area}/{$route}.php" => $this->render('routes'),
            "{$base}/views/{$route}/index.blade.php" => $this->render('view-index'),
            "{$base}/views/{$route}/_form.blade.php" => $this->render('view-form'),
            "{$base}/views/{$route}/create.blade.php" => $this->render('view-create'),
            "{$base}/views/{$route}/edit.blade.php" => $this->render('view-edit'),
            "{$base}/views/{$route}/show.blade.php" => $this->render('view-show'),
            "{$base}/lang/bn/{$route}.php" => $this->render('lang', ['lang_array' => $this->langArray('bn'), 'locale_name' => 'Bangla']),
            "{$base}/lang/en/{$route}.php" => $this->render('lang', ['lang_array' => $this->langArray('en'), 'locale_name' => 'English']),
            "{$base}/Tests/{$model}CrudTest.php" => $this->render('test'),
        ];
    }

    /** Module folder, relative to the application folder: app/Modules/Items. */
    public function moduleDir(): string
    {
        return "app/Modules/{$this->folder}";
    }

    /** Folder of the migration this module writes, relative to the application folder. */
    public function migrationDir(): string
    {
        return $this->sharedModel() ? 'database/migrations' : $this->moduleDir().'/Database/Migrations';
    }

    /** True when the model is used by several modules and lives in app/Models. */
    public function sharedModel(): bool
    {
        return (bool) ($this->definition['shared_model'] ?? false);
    }

    /** Namespace of the module: App\Modules\Items. */
    public function moduleNamespace(): string
    {
        return 'App\\Modules\\'.$this->folder;
    }

    /** View namespace: the folder in snake case (Items → items, PlatformAdmins → platform_admins). */
    public function viewNamespace(): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $this->folder));
    }

    /**
     * Full class name of a model named in the definition. A class name with a
     * namespace is kept; this module's own model, or one that exists in the
     * module's Models folder, is the module's; anything else is shared (App\Models).
     */
    public function modelClass(string $model): string
    {
        if (str_contains($model, '\\')) {
            return ltrim($model, '\\');
        }

        $own = $model === $this->definition['model'] && ! $this->sharedModel();
        $inModule = $this->modulePath !== null && is_file($this->modulePath.'/Models/'.$model.'.php');

        return ($own || $inModule) ? $this->moduleNamespace().'\\Models\\'.$model : 'App\\Models\\'.$model;
    }

    /** True when every record belongs to one business (business_id, SRS M02.04 data isolation). */
    public function scoped(): bool
    {
        return ($this->definition['scope'] ?? null) === 'business';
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

        $all = $this->fields;
        // Fields on the add and edit forms; the others are set by the controller.
        $fields = array_filter($all, fn (FieldType $f) => $f->onForm());
        $byGroup = fn (string $group) => array_keys(array_filter($fields, fn (FieldType $f) => $f->inputGroup() === $group));
        $listed = array_filter($all, fn (FieldType $f) => $f->listed());
        $permission = $this->definition['permission'] ?? null;
        $allow = fn (string $action) => $permission ? "@allowed('{$permission}.{$action}')" : '';
        $endAllow = $permission ? '@endallowed' : '';
        $searchField = $this->searchFields()[0];

        return [
            'Model' => $d['model'],
            'table' => $d['table'],
            'route' => $d['route'],
            'area' => $this->area(),
            'Area' => ucfirst($this->area()),
            'route_name' => $this->area().'.'.$d['route'],
            'view' => $this->viewNamespace().'::'.$d['route'],
            'module_ns' => $this->moduleNamespace(),
            'model_class' => $this->modelClass($d['model']),
            'model_ns' => substr($this->modelClass($d['model']), 0, (int) strrpos($this->modelClass($d['model']), '\\')),
            'module_dir' => $this->moduleDir(),
            'lang' => $d['route'],
            'var' => $var,
            'vars' => $vars,
            'module' => $d['module'],
            'title_en' => $d['labels']['en']['title'],
            'definition' => $this->definitionName,
            // No per_page in the definition: the list size from config/hisabdali.php.
            'per_page' => isset($d['per_page']) ? (string) (int) $d['per_page'] : "config('hisabdali.lists.per_page')",
            'fillable' => FieldType::phpList(array_keys($fields)),
            'defaults' => $this->phpArray($this->defaults(), 1),
            'casts' => $this->phpArray(array_filter(array_map(fn (FieldType $f) => $f->castSource(), $all)), 2),
            'searchable_list' => implode(', ', $this->searchFields()),
            'search_where' => $this->searchWhere(),
            'columns' => $this->columns(),
            'model_imports' => $this->modelImports(),
            'model_uses' => $this->scoped() ? "\n    use BelongsToBusiness;\n" : '',
            'relations' => $this->relations(),
            'route_middleware' => $this->routeMiddleware(),
            'allow_create' => $allow('create'),
            'allow_update' => $allow('update'),
            'allow_delete' => $allow('delete'),
            'end_allow' => $endAllow,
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
                $all,
            )),
            'example_first' => $this->phpArray($d['examples'][0], 1),
            'example_second' => $this->phpArray($d['examples'][1], 1),
            'required_fields' => FieldType::phpList(array_keys(array_filter($fields, fn (FieldType $f) => $f->required()))),
            'unique_fields' => FieldType::phpList(array_keys(array_filter($fields, fn (FieldType $f) => $f->unique()))),
            'locked_fields' => FieldType::phpList(array_keys(array_filter($fields, fn (FieldType $f) => ! $f->editable()))),
            'search_field' => $searchField,
            'first_label_bn' => var_export($d['labels']['bn']['fields'][array_key_first($fields)], true),
            'first_label_en' => var_export($d['labels']['en']['fields'][array_key_first($fields)], true),
            'area_user' => var_export($this->area(), true),
        ];
    }

    /** Migration columns. In a business-scoped table a unique field is unique within the business. */
    private function columns(): string
    {
        $lines = [];
        $uniques = [];

        if ($this->scoped()) {
            $lines[] = "            // The business this record belongs to (SRS M02.04: one business never sees another's data).";
            $lines[] = "            \$table->foreignUuid('business_id')->constrained()->cascadeOnDelete();";
        }

        foreach ($this->fields as $name => $field) {
            $column = $field->columnSource();

            if ($this->scoped() && $field->unique()) {
                $column = str_replace('->unique()', '', $column);
                $uniques[] = "            \$table->unique(['business_id', '{$name}']);";
            }

            $lines[] = '            '.$column;
        }

        return implode("\n", array_merge($lines, $uniques));
    }

    private function modelImports(): string
    {
        $imports = [];

        if ($this->scoped()) {
            $imports[] = 'use App\\Models\\Concerns\\BelongsToBusiness;';
        }

        if ($this->relationFields() !== []) {
            $imports[] = 'use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;';
        }

        return $imports === [] ? '' : implode("\n", $imports)."\n";
    }

    /** @return array<string, FieldType> */
    private function relationFields(): array
    {
        return array_filter($this->fields, fn (FieldType $f) => $f->type() === 'relation');
    }

    private function relations(): string
    {
        $methods = [];

        foreach ($this->relationFields() as $name => $field) {
            $model = '\\'.$field->modelClass();
            $method = $field->relationName();
            $methods[] = "\n    public function {$method}(): BelongsTo\n    {\n        return \$this->belongsTo({$model}::class, '{$name}');\n    }";
        }

        return implode("\n", $methods);
    }

    /** Permission checks per page (SRS FR-M02.03-02, §2.4), when the definition names a permission. */
    private function routeMiddleware(): string
    {
        $key = $this->definition['permission'] ?? null;

        if (! $key) {
            return '';
        }

        return "\n    ->middlewareFor(['index', 'show'], 'permission:{$key}.view')"
            ."\n    ->middlewareFor(['create', 'store'], 'permission:{$key}.create')"
            ."\n    ->middlewareFor(['edit', 'update'], 'permission:{$key}.update')"
            ."\n    ->middlewareFor('destroy', 'permission:{$key}.delete')";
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
        $names = array_keys(array_filter($this->fields, fn (FieldType $f) => $f->type() === 'boolean' && $f->onForm()));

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
            if (! $field->onForm()) {
                continue;
            }

            $rule = '['.($field->type() === 'boolean' ? "'required'" : ($field->required() ? "'required'" : "'nullable'")).', '.$field->ruleSource();

            if ($field->unique()) {
                $where = $this->scoped() ? "->where('business_id', \\App\\Support\\Access\\CurrentBusiness::id())" : '';
                $rule .= ", Rule::unique('{$this->definition['table']}', '{$name}'){$where}->ignore(\$this->route('{$var}'))";
            }

            $rule .= ']';

            if (! $field->editable()) {
                $rule = "\$this->creating() ? {$rule} : ['exclude']";
            }

            $lines[] = "            '{$name}' => {$rule},";

            if ($item = $field->itemRuleSource()) {
                $lines[] = "            '{$name}.*' => ".($field->editable() ? $item : "\$this->creating() ? {$item} : ['exclude']").',';
            }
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
