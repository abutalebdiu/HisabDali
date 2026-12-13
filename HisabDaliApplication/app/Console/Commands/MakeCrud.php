<?php

namespace App\Console\Commands;

use App\Support\Crud\CrudBuilder;
use App\Support\Modules\Modules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Builds a full CRUD module from a definition in
 * app/Modules/<Module>/crud/<name>.php, using the stubs in stubs/crud/.
 * Every file goes into that module's folder. See crud/README.md.
 *
 * A new module: make the folder and its definition first, for example
 * app/Modules/Expenses/crud/expenses.php, then run the command.
 *
 *     php artisan hisab:crud units          # make the files, skip any that exist
 *     php artisan hisab:crud units --dry    # list the files without writing
 *     php artisan hisab:crud units --force  # overwrite (your hand edits are lost)
 */
class MakeCrud extends Command
{
    protected $signature = 'hisab:crud
        {definition : Name of the definition file in app/Modules/*/crud/, without .php}
        {--force : Overwrite files that already exist}
        {--dry : Only list the files}';

    protected $description = 'Make model, migration, validation, controller, routes, Bangla/English views and tests from a module crud definition';

    public function handle(): int
    {
        $name = (string) $this->argument('definition');

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            $this->error('Use the definition file name, for example: units');

            return self::FAILURE;
        }

        $path = Modules::crudDefinitions()[$name] ?? null;

        if ($path === null) {
            $this->error("No definition named {$name}.php in app/Modules/*/crud/");

            return self::FAILURE;
        }

        $modulePath = dirname($path, 2);

        try {
            $builder = new CrudBuilder(require $path, base_path('stubs/crud'), $name, basename($modulePath), $modulePath);
            $files = $builder->files(now()->format('Y_m_d_His'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // One migration per table: reuse the existing file name if there is one.
        $migrationDir = $builder->migrationDir();
        $existing = glob(base_path($migrationDir.'/*'.$builder->migrationSuffix())) ?: [];

        foreach (array_keys($files) as $file) {
            if (str_starts_with($file, $migrationDir.'/') && $existing !== []) {
                $files[$migrationDir.'/'.basename($existing[0])] = $files[$file];
                unset($files[$file]);
            }
        }

        $rows = [];

        foreach ($files as $relative => $content) {
            $target = base_path($relative);
            $exists = is_file($target);

            if ($this->option('dry')) {
                $rows[] = [$relative, $exists ? 'exists' : 'new'];

                continue;
            }

            if ($exists && ! $this->option('force')) {
                $rows[] = [$relative, 'skipped (exists)'];

                continue;
            }

            File::ensureDirectoryExists(dirname($target));
            File::put($target, $content);
            $rows[] = [$relative, $exists ? 'overwritten' : 'created'];
        }

        $this->table(['File', 'Result'], $rows);

        if (! $this->option('dry')) {
            $this->info('Next: php artisan migrate, then php artisan test --filter='.basename(array_key_last($files), '.php'));
        }

        return self::SUCCESS;
    }
}
