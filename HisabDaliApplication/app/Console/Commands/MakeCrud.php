<?php

namespace App\Console\Commands;

use App\Support\Crud\CrudBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Builds a full CRUD module from a definition in crud/<name>.php, using the
 * stubs in stubs/crud/. See crud/README.md.
 *
 *     php artisan hisab:crud units          # make the files, skip any that exist
 *     php artisan hisab:crud units --dry    # list the files without writing
 *     php artisan hisab:crud units --force  # overwrite (your hand edits are lost)
 */
class MakeCrud extends Command
{
    protected $signature = 'hisab:crud
        {definition : Name of the definition file in crud/, without .php}
        {--force : Overwrite files that already exist}
        {--dry : Only list the files}';

    protected $description = 'Make model, migration, validation, controller, routes, Bangla/English views and tests from a crud/ definition';

    public function handle(): int
    {
        $name = (string) $this->argument('definition');

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            $this->error('Use the definition file name, for example: units');

            return self::FAILURE;
        }

        $path = base_path("crud/{$name}.php");

        if (! is_file($path)) {
            $this->error("No definition at crud/{$name}.php");

            return self::FAILURE;
        }

        try {
            $builder = new CrudBuilder(require $path, base_path('stubs/crud'), $name);
            $files = $builder->files(now()->format('Y_m_d_His'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // One migration per table: reuse the existing file name if there is one.
        $existing = glob(database_path('migrations/*'.$builder->migrationSuffix())) ?: [];

        foreach (array_keys($files) as $file) {
            if (str_starts_with($file, 'database/migrations/') && $existing !== []) {
                $files['database/migrations/'.basename($existing[0])] = $files[$file];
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
