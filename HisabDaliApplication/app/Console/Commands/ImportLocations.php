<?php

namespace App\Console\Commands;

use App\Modules\Locations\Requests\LocationImportRequest;
use App\Modules\Locations\Support\Import\ImportException;
use App\Modules\Locations\Support\Import\ImportLevels;
use App\Modules\Locations\Support\Import\PlaceImports;
use Illuminate\Console\Command;

/**
 * M03.05 The import of places on the server, for files too big for a form.
 * Compares and shows the numbers; writes only with --apply, else the import
 * waits at /admin/location_imports. The scheduler calls it with --waiting.
 * Added by hand (batch 50).
 */
class ImportLocations extends Command
{
    protected $signature = 'hisab:locations-import {file? : a CSV file on this server} {--level= : upazila, thana, union, pourashava, ward, village or mahalla} {--source=admin : bbs, gazette or admin} {--note= : where the list comes from} {--apply : write it, if there is no error} {--waiting : take up what no queue worker took}';

    protected $description = 'Compare a CSV file of places with the list, and bring it in with --apply';

    public function handle(): int
    {
        if ($this->option('waiting')) {
            PlaceImports::runWaiting();

            return self::SUCCESS;
        }

        $file = (string) $this->argument('file');
        $level = (string) $this->option('level');
        $source = (string) $this->option('source');
        $note = trim((string) $this->option('note'));

        if (! is_file($file) || ! array_key_exists($level, ImportLevels::ALL) || ! in_array($source, LocationImportRequest::SOURCES, true) || mb_strlen($note) < PlaceImports::rule('note_min') || mb_strlen($note) > PlaceImports::rule('note_max')) {
            $this->error(__('location_imports.console.usage', ['levels' => implode(' | ', array_keys(ImportLevels::ALL)), 'sources' => implode(' | ', LocationImportRequest::SOURCES), 'min' => PlaceImports::rule('note_min')]));

            return self::INVALID;
        }

        try {
            $import = PlaceImports::upload(['level_type' => $level, 'scope_level' => null, 'scope_location_id' => null, 'source' => $source, 'source_note' => $note], $file, basename($file), null);
            PlaceImports::compare((string) $import->getKey());
            $import->refresh();

            foreach ($import->counts ?? [] as $what => $n) {
                $this->line(__('location_imports.counts.'.$what).': '.$n);
            }

            if ($import->status !== 'ready') {
                $this->error($import->reason ?? __('location_imports.msg.invalid', ['count' => $import->counted('error')]));
                foreach ($import->samples['error'] ?? [] as $row) {
                    $this->line($row['row'].'  '.$row['key'].'  '.$row['text']);
                }
                $import->errors_path !== null && $this->line(PlaceImports::disk()->path($import->errors_path));

                return self::FAILURE;
            }

            if (! $this->option('apply')) {
                $this->line(__('location_imports.console.look', ['url' => route('admin.location_imports.show', $import->getKey())]));

                return self::SUCCESS;
            }

            PlaceImports::startApply($import, null);
            PlaceImports::apply((string) $import->getKey());
            $import->refresh();
        } catch (ImportException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($import->status !== 'applied') {
            $this->error((string) $import->reason);

            return self::FAILURE;
        }

        $this->info(__('location_imports.msg.applied'));

        return self::SUCCESS;
    }
}
