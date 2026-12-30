<?php

namespace App\Modules\Locations\Support\Import;

use App\Models\User;
use App\Modules\Locations\Jobs\ApplyLocationImport;
use App\Modules\Locations\Jobs\ValidateLocationImport;
use App\Modules\Locations\Models\LocationImport;
use App\Modules\Locations\Support\Levels;
use App\Modules\Locations\Support\LocationsVersion;
use App\Support\Audit\Audit;
use App\Support\Site\PlaceNames;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * M03.05 The import of places, the only writer of location_imports (batch 50,
 * added by hand):
 *
 *   uploaded -> validating -> ready | invalid
 *   ready, failed -> applying -> applied | failed      (or ready again when the places changed in between)
 *   ready, invalid, failed -> cancelled
 *
 * Each step is taken with one UPDATE that names the state before, so a job
 * that comes twice does its work once. The work runs in the queue "imports";
 * without a worker the scheduler takes up what waits longer than
 * requeue_minutes (hisab:locations-import --waiting). Applying compares again
 * inside its transaction and writes only if that gives what the admin saw.
 */
final class PlaceImports
{
    public const CAN_APPLY = ['ready', 'failed'];

    public const CAN_CANCEL = ['ready', 'invalid', 'failed'];

    // ------------------------------------------------------------ steps of a person

    /** @param array{level_type: string, scope_level: ?string, scope_location_id: ?string, source: string, source_note: string} $data */
    public static function upload(array $data, string $path, string $name, ?User $by): LocationImport
    {
        if (filesize($path) > self::rule('max_kb') * 1024) {
            throw ImportException::of('too_big');
        }

        $rows = (new PlaceFile($path))->count(self::rule('max_rows'));

        if ($rows > self::rule('max_rows')) {
            throw ImportException::of('too_many_rows');
        }

        $sha = hash_file('sha256', $path);
        $import = new LocationImport;
        $import->forceFill($data + [
            'file_name' => mb_substr(basename($name), 0, 200), 'file_sha256' => $sha, 'status' => 'uploaded', 'rows_total' => $rows, 'uploaded_by' => $by?->getKey(),
        ]);
        $import->{$import->getKeyName()} = $import->newUniqueId();
        $import->file_path = 'location_imports/'.$import->getKey().'/file.csv';

        if (self::sameFile($sha, $data['level_type'], $data['scope_location_id'])->exists()) {
            throw ImportException::of('same_file');
        }

        self::disk()->put($import->file_path, fopen($path, 'rb'));

        try {
            DB::transaction(function () use ($import) {
                $import->save();
                Audit::record('core.location.import.uploaded', $import, summary: __('location_imports.audit.uploaded', ['file' => $import->file_name], 'bn'), meta: ['level' => $import->level_type, 'source' => $import->source, 'rows' => $import->rows_total]);
            });
        } catch (Throwable $e) {
            self::disk()->deleteDirectory('location_imports/'.$import->getKey());

            // Two pressed at once: the unique index let one through.
            throw self::isUnique($e) ? ImportException::of('same_file') : $e;
        }

        return $import;
    }

    /** Let the comparison be made in the background. */
    public static function queueCompare(LocationImport $import): void
    {
        ValidateLocationImport::dispatch((string) $import->getKey(), app()->getLocale())->afterCommit();
    }

    /** "Apply": the state changes at once, the writing runs in the background. */
    public static function startApply(LocationImport $import, ?User $by, bool $swaps = false): void
    {
        // Batch 51: names that go to a neighbour take the records along; that needs a tick of its own.
        if ($import->counted('swapped') > 0 && ! $swaps) {
            throw ImportException::of('swaps');
        }

        if ($import->file_path === null || ! self::disk()->exists($import->file_path)) {
            throw ImportException::of('file_gone');
        }

        try {
            $taken = DB::transaction(fn () => LocationImport::query()->whereKey($import->getKey())->whereIn('status', self::CAN_APPLY)
                ->update(['status' => 'applying', 'applied_by' => $by?->getKey(), 'reason' => null, 'started_at' => null, 'updated_at' => now()]));
        } catch (QueryException $e) {
            throw self::isUnique($e) ? ImportException::of('busy') : $e;
        }

        if ($taken === 0) {
            throw ImportException::of(LocationImport::query()->whereKey($import->getKey())->value('status') === 'applying' ? 'busy' : 'state');
        }

        $import->refresh();
    }

    public static function queueApply(LocationImport $import): void
    {
        ApplyLocationImport::dispatch((string) $import->getKey(), app()->getLocale())->afterCommit();
    }

    public static function cancel(LocationImport $import): void
    {
        DB::transaction(function () use ($import) {
            $taken = LocationImport::query()->whereKey($import->getKey())->whereIn('status', self::CAN_CANCEL)
                ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);

            if ($taken === 0) {
                throw ImportException::of('state');
            }

            Audit::record('core.location.import.cancelled', $import, summary: __('location_imports.audit.cancelled', ['file' => $import->file_name], 'bn'));
        });

        $import->refresh();
    }

    // ------------------------------------------------------------ the work

    /** The comparison: uploaded -> ready or invalid. Nothing when another worker has it. */
    public static function compare(string $id): void
    {
        if (LocationImport::query()->whereKey($id)->where('status', 'uploaded')->update(['status' => 'validating', 'started_at' => now(), 'rows_done' => 0, 'updated_at' => now()]) === 0) {
            return;
        }

        $import = LocationImport::query()->findOrFail($id);
        $report = null;

        try {
            $report = new PlaceReport($import->getKey());
            $compare = self::comparison($import, fn (string $what, int $row, array $info) => $report->take($what, $row, $info));
            $compare->run(new PlaceFile(self::disk()->path($import->file_path)), fn (int $n) => LocationImport::query()->whereKey($id)->update(['rows_done' => $n, 'updated_at' => now()]));
            $paths = $report->keep(self::disk());
            $errors = $compare->counts['error'];

            $import->forceFill([
                'status' => $errors > 0 ? 'invalid' : 'ready',
                'counts' => $compare->counts + ($import->level_type === 'upazila' ? $report->users() : []),
                'samples' => $report->samples, 'fingerprint' => $compare->fingerprint,
                'diff_path' => $paths['diff'], 'errors_path' => $errors > 0 ? $paths['errors'] : null, 'validated_at' => now(), 'reason' => null,
            ])->save();
        } catch (ImportException $e) {
            $import->refresh()->forceFill(['status' => 'invalid', 'reason' => $e->getMessage(), 'validated_at' => now()])->save();
        } catch (Throwable $e) {
            report($e);
            // Without what could not be saved: else this would fail too and the file would be taken up again and again.
            $import->refresh()->forceFill(['status' => 'invalid', 'reason' => __('location_imports.errors.unknown'), 'validated_at' => now()])->save();
        } finally {
            $report?->close();
        }
    }

    /** The writing: applying -> applied, all of it or nothing. */
    public static function apply(string $id): void
    {
        if (LocationImport::query()->whereKey($id)->where('status', 'applying')->whereNull('started_at')->update(['started_at' => now(), 'updated_at' => now()]) === 0) {
            return;
        }

        $import = LocationImport::query()->findOrFail($id);
        // A worker has nobody signed in: the log names the admin who pressed "apply".
        $by = $import->applier;
        $as = $by === null ? 'system' : 'admin';

        try {
            $done = DB::transaction(function () use ($import, $by, $as) {
                $counts = self::write($import, new PlaceWriter($import->level_type, true, $import->source, $by));

                if ($counts === null) {
                    return false;
                }

                $import->forceFill(['status' => 'applied', 'applied_at' => now(), 'reason' => null, 'counts' => $counts + (array) $import->counts])->save();
                LocationsVersion::bump();
                Audit::record('core.location.import.applied', $import, summary: __('location_imports.audit.applied', ['file' => $import->file_name], 'bn'), meta: array_intersect_key($counts, ['new' => 1, 'renamed' => 1, 'moved' => 1, 'filled' => 1, 'swapped' => 1, 'swap_records' => 1]) + ['level' => $import->level_type], actor: $by, actorType: $as);

                return true;
            });

            PlaceNames::changed();
            // Places changed since the comparison: the admin sees the new one before anything is written.
            $done || self::compareAgain($import);
        } catch (Throwable $e) {
            $e instanceof ImportException || report($e);
            PlaceNames::changed();
            $import->refresh()->forceFill(['status' => 'failed', 'reason' => $e instanceof ImportException ? $e->getMessage() : __(self::isUnique($e) ? 'location_imports.errors.taken' : 'location_imports.errors.database')])->save();
            Audit::record('core.location.import.failed', $import, summary: __('location_imports.audit.failed', ['file' => $import->file_name], 'bn'), actor: $by, actorType: $as);
        }
    }

    /** Compare and write under a lock on the table. Null when the comparison no longer gives what was shown. @return ?array<string, int> */
    private static function write(LocationImport $import, PlaceWriter $writer, bool $gentle = false, ?string $path = null): ?array
    {
        // Other people read on; whoever wants to change a place of this level waits until the end.
        DB::statement('LOCK TABLE '.(new (ImportLevels::ALL[$import->level_type][0]))->getTable().' IN SHARE ROW EXCLUSIVE MODE');
        $problem = null;
        $compare = self::comparison($import, function (string $what, int $row, array $info) use ($writer, &$problem) {
            $what === 'error' ? $problem ??= $row.': '.implode(' ', $info['messages']) : $writer->take($what, $info);
        }, $gentle);
        $compare->run(new PlaceFile($path ?? self::disk()->path($import->file_path)));

        // A list of the app's own leaves a row out that no longer fits, for example unions of an upazila an admin retired.
        if (! $gentle && ($problem !== null || $compare->fingerprint !== $import->fingerprint)) {
            return null;
        }

        $writer->write();

        return $compare->counts;
    }

    private static function compareAgain(LocationImport $import): void
    {
        $import->refresh()->forceFill(['status' => 'uploaded', 'started_at' => null])->save();
        self::compare((string) $import->getKey());
        LocationImport::query()->whereKey($import->getKey())->where('status', 'ready')->update(['reason' => __('location_imports.changed_since')]);
    }

    private static function comparison(LocationImport $import, callable $tell, bool $gentle = false): PlaceCompare
    {
        if ($import->scope_level !== null) {
            $place = Levels::model($import->scope_level)::query()->find($import->scope_location_id);
            $place?->isActive() || throw ImportException::of('scope_gone');
        }

        return new PlaceCompare($import->level_type, $import->scope_level, $import->scope_location_id, $gentle, $tell);
    }

    // ------------------------------------------------------------ lists the app ships

    /**
     * One of the app's own lists (LocationSeeder): brought in once, known by its content. Only fills and adds, so what an
     * admin changed stays. True when something was done.
     */
    public static function ship(string $path, string $level, string $source, string $note): bool
    {
        $sha = hash_file('sha256', $path);

        if (LocationImport::query()->where('file_sha256', $sha)->where('level_type', $level)->where('status', 'applied')->exists()) {
            return false;
        }

        DB::transaction(function () use ($path, $level, $source, $note, $sha) {
            $import = (new LocationImport)->forceFill(['level_type' => $level, 'source' => $source, 'source_note' => $note, 'file_name' => basename($path), 'file_sha256' => $sha]);
            $counts = self::write($import, new PlaceWriter($level, false, $source), true, $path);
            $import->forceFill(['status' => 'applied', 'counts' => $counts, 'rows_total' => array_sum(array_diff_key($counts, ['missing' => 1, 'same_name' => 1, 'swapped' => 1, 'twin' => 1, 'swap_records' => 1])), 'validated_at' => now(), 'applied_at' => now()])->save();
            LocationsVersion::bump();
            Audit::record('core.location.import.applied', $import, summary: __('location_imports.audit.applied', ['file' => $import->file_name], 'bn'), actorType: 'system');
        });
        PlaceNames::changed();

        return true;
    }

    // ------------------------------------------------------------ the scheduler

    /** Imports no worker took, or whose worker went away. */
    public static function waiting(): bool
    {
        return self::late()->exists();
    }

    /** Take them up here. Returns how many. */
    public static function runWaiting(): int
    {
        $n = 0;

        foreach (self::late()->orderBy('created_at')->get() as $import) {
            $n++;

            if ($import->started_at !== null) {
                // The worker stopped in the middle. A transaction that did not end wrote nothing.
                LocationImport::query()->whereKey($import->getKey())->where('status', $import->status)->where('started_at', $import->started_at)
                    ->update($import->status === 'validating' ? ['status' => 'uploaded', 'started_at' => null] : ['status' => 'failed', 'reason' => __('location_imports.errors.stopped')]);
            }

            match ($import->fresh()->status) {
                'uploaded' => self::compare((string) $import->getKey()),
                'applying' => self::apply((string) $import->getKey()),
                default => null,
            };
        }

        return $n;
    }

    private static function late()
    {
        $wait = now()->subMinutes(self::rule('requeue_minutes'));
        $gone = now()->subMinutes(self::rule('job_minutes') + 5);

        return LocationImport::query()->where(fn ($q) => $q
            ->where(fn ($w) => $w->whereIn('status', ['uploaded', 'applying'])->whereNull('started_at')->where('updated_at', '<', $wait))
            ->orWhere(fn ($w) => $w->whereIn('status', ['validating', 'applying'])->where('started_at', '<', $gone)));
    }

    /** The files of old imports go after file_days; the line in the list stays. */
    public static function purgeFiles(): int
    {
        $n = 0;

        foreach (LocationImport::query()->whereNotNull('file_path')->whereNull('files_deleted_at')->whereNotIn('status', ['validating', 'applying'])->where('created_at', '<', now()->subDays(self::rule('file_days')))->limit(200)->get() as $import) {
            self::disk()->deleteDirectory('location_imports/'.$import->getKey());
            $import->forceFill(['file_path' => null, 'diff_path' => null, 'errors_path' => null, 'files_deleted_at' => now()])->save();
            $n++;
        }

        return $n;
    }

    public static function disk(): Filesystem
    {
        return Storage::disk((string) config('hisabdali.locations.import.disk'));
    }

    public static function rule(string $key): int
    {
        return (int) config('hisabdali.locations.import.'.$key);
    }

    private static function sameFile(string $sha, string $level, ?string $scope)
    {
        return LocationImport::query()->where('file_sha256', $sha)->where('level_type', $level)->where('scope_location_id', $scope)->whereNotIn('status', ['cancelled', 'invalid']);
    }

    private static function isUnique(Throwable $e): bool
    {
        return $e instanceof QueryException && ($e->errorInfo[0] ?? '') === '23505';
    }
}
