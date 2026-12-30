<?php

namespace App\Modules\SystemHealth\Support;

use App\Models\Setting;
use App\Models\User;
use App\Modules\SystemHealth\Models\BackupRun;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M26.02 The backup this server makes by itself every night (hisab:backup,
 * routes/console.php). Added by hand (batch 49).
 *
 * One after the other, only one at a time:
 *  1. the database with pg_dump (custom format), read at one moment; how many
 *     rows it holds and digests of the audit log are counted at that very
 *     moment (facts), so a restore test can compare to the row;
 *  2. the uploaded files (storage/app/private and public) with tar: once a
 *     week all of them, on the other nights only what is new or changed since
 *     that full one. To bring them back: open the full one, then the newest
 *     smaller one over it. hisab-files.txt inside lists every file there was;
 *  3. each is written as ".part", looked at (pg_restore --list, tar --list),
 *     locked when HISAB_BACKUP_KEY is set, looked at again, and only then
 *     gets its name; rights 0600;
 *  4. copies to the second place, then old ones go (BackupStore).
 *
 * On by itself in production, off everywhere else, unless HISAB_BACKUP says
 * so. A web page never makes one: the admin's press only writes a wish
 * (ask()), which the scheduler takes up in its next minute.
 */
final class Backups
{
    private const LOCK = 'backup:run';

    private const WISH = 'backup.wanted';

    /** Is the nightly backup on? HISAB_BACKUP, else: production, or a command of one's own in the settings. */
    public static function on(): bool
    {
        $set = HealthSettings::get('backup.on');

        return $set === null || $set === '' ? app()->isProduction() || self::ownCommand() !== null : filter_var($set, FILTER_VALIDATE_BOOL);
    }

    public static function time(): string
    {
        $time = (string) HealthSettings::get('backup.time');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1 ? $time : '01:10';
    }

    /**
     * Everything of one night. By hand it also runs where the nightly one is off.
     *
     * @param  ?string  $only  base or files
     * @return array{status: string, runs: list<array{kind: string, status: string, run_id?: string, error_code?: string, detail?: string}>, removed: int}
     */
    public static function run(bool $byHand = false, ?string $only = null, ?User $by = null): array
    {
        if (! $byHand && ! self::on()) {
            return ['status' => 'disabled', 'runs' => [], 'removed' => 0];
        }

        $lock = Cache::lock(self::LOCK, max(1, (int) HealthSettings::get('backup.lock_hours')) * 3600);
        if (! $lock->get()) {
            return ['status' => 'busy', 'runs' => [], 'removed' => 0];
        }

        try {
            self::tidy();
            RestoreRun::clear();
            $runs = [];
            $only !== 'files' && $runs[] = ['kind' => 'base'] + self::database($by);
            // Files after the database: a paper the database knows is then in the copy of the files too.
            $only !== 'base' && HealthSettings::get('backup.files') && $runs[] = ['kind' => 'files'] + self::files($by);

            BackupStore::copyWaiting();
            $good = array_filter($runs, fn ($r) => $r['status'] !== 'ok') === [];

            return ['status' => $good ? 'ok' : 'failed', 'runs' => $runs, 'removed' => $good ? BackupStore::prune() : 0];
        } finally {
            $lock->release();
        }
    }

    /** An admin's wish for a backup now. @return bool false: one is asked for already */
    public static function ask(User $admin): bool
    {
        $new = Setting::query()->firstOrCreate(['key' => self::WISH], ['value' => ['by' => (string) $admin->getKey(), 'at' => now()->toIso8601String()]])->wasRecentlyCreated;
        $new && Audit::record('admin.backup.asked', null, summary: __('backup_jobs.audit.asked', [], 'bn'), business: false);

        return $new;
    }

    /** Nothing could be done just now: the wish waits for the next minute. @param array{by: ?User} $wish */
    public static function wishAgain(array $wish): void
    {
        Setting::query()->firstOrCreate(['key' => self::WISH], ['value' => ['by' => $wish['by']?->getKey(), 'at' => now()->toIso8601String()]]);
    }

    public static function wanted(): bool
    {
        return Setting::query()->whereKey(self::WISH)->exists();
    }

    /** Takes the wish up: whoever deletes the row makes the backup. @return ?array{by: ?User} */
    public static function takeWish(): ?array
    {
        $wish = Setting::query()->find(self::WISH);

        return $wish !== null && Setting::query()->whereKey(self::WISH)->delete() === 1 ? ['by' => User::query()->find($wish->value['by'] ?? null)] : null;
    }

    /** The database. @return array{status: string, run_id: string, error_code?: string, detail?: string} */
    public static function database(?User $by = null): array
    {
        return self::guarded('base', $by, function (BackupRun $run, string $part): array {
            $last = (int) BackupStore::own()->where('kind', 'base')->latest('finished_at')->value('size_bytes');

            if (($command = self::ownCommand()) !== null) {
                $result = BackupTools::run(array_map(fn ($x) => str_replace('{file}', $part, (string) $x), $command), BackupTools::env());
                $result->successful() && is_file($part) || throw BackupTools::error($result);

                return [];
            }

            $db = BackupTools::open('hisab_backup');

            try {
                $server = BackupTools::server($db);
                $dump = BackupTools::pg('pg_dump', $server);
                $look = BackupTools::pg('pg_restore', $server);
                BackupStore::needRoom(self::copies() * (int) ($last > 0 ? $last * 1.3 : $db->selectOne('SELECT pg_database_size(current_database()) AS n')->n));

                // One picture of the database for the counts and for pg_dump.
                $db->beginTransaction();
                $db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
                $snapshot = (string) $db->selectOne('SELECT pg_export_snapshot() AS s')->s;
                $db->statement('SET LOCAL idle_in_transaction_session_timeout = 0');
                $facts = RestoreChecks::facts($db);

                $result = BackupTools::run([$dump, '--format=custom', '--no-password', '--lock-wait-timeout=120000', '--snapshot='.$snapshot,
                    ...array_map(fn ($t) => '--exclude-table-data=public.'.$t, (array) HealthSettings::get('backup.skip_rows_of')), '--file='.$part], BackupTools::env());
                $result->successful() && is_file($part) || throw BackupTools::error($result);
            } finally {
                BackupTools::close('hisab_backup');
            }

            $list = BackupTools::run([$look, '--list', $part]);
            $list->successful() && str_contains($list->output(), 'TABLE DATA') || throw new BackupException('unreadable', $list->errorOutput());

            return ['facts' => $facts];
        });
    }

    /** The uploaded files. @return array{status: string, run_id: string, error_code?: string, detail?: string} */
    public static function files(?User $by = null): array
    {
        return self::guarded('files', $by, function (BackupRun $run, string $part): array {
            $full = BackupStore::own()->where('kind', 'files')->whereNull('full_run_id')->where('started_at', '>', now()->subDays(max(1, (int) HealthSettings::get('backup.files_full_days')))->addHours(2))
                ->orderByDesc('started_at')->get()->first(BackupStore::here(...));
            $since = $full === null ? 0 : $full->started_at->getTimestamp() - 60;

            $tar = BackupTools::tar();
            $tmp = $part.'.dir';
            is_dir($tmp) || mkdir($tmp, 0700);
            try {
                [$all, $bytes, $count] = self::list($tmp, $since);
            } catch (\UnexpectedValueException $e) {
                throw new BackupException('files_rights', $e->getMessage());
            }
            BackupStore::needRoom(self::copies() * (int) ($bytes * 1.02));

            $result = BackupTools::run([$tar, '--create', '--file='.$part, '--directory='.$tmp, 'hisab-files.txt',
                '--directory='.storage_path('app'), '--null', '--no-recursion', '--ignore-failed-read', '--files-from='.$tmp.'/list']);
            // 1: a file was changed or deleted while it was read; the rest is there.
            in_array($result->exitCode(), [0, 1], true) && is_file($part) || throw BackupTools::error($result);

            $look = BackupTools::run([$tar, '--list', '--file='.$part]);
            $look->successful() || throw new BackupException('unreadable', $look->errorOutput());

            return ['full_run_id' => $full?->getKey(), 'facts' => ['files' => $count, 'all' => $all, 'bytes' => $bytes]];
        });
    }

    /** What the pages and the checks say about it. @return array<string, mixed> */
    public static function state(): array
    {
        $last = fn (string $kind) => BackupStore::own()->where('kind', $kind)->latest('finished_at')->first();

        return [
            'on' => self::on(),
            'own_command' => self::ownCommand() !== null,
            'time' => self::time(),
            'key' => BackupCrypt::state(),
            'far' => BackupStore::far(),
            'base' => $last('base'),
            'files' => $last('files'),
            'files_on' => (bool) HealthSettings::get('backup.files'),
            'failed' => array_values(array_filter(array_map(self::lastFailed(...), ['base', 'files']))),
            'wanted' => self::wanted(),
            'restore_on' => filter_var(HealthSettings::get('backup.restore_test'), FILTER_VALIDATE_BOOL),
            'keep' => (array) HealthSettings::get('backup.keep') + ['files' => (int) HealthSettings::get('backup.files_keep_days')],
        ];
    }

    /** The last run of a kind, when it failed and no good one came after it. */
    public static function lastFailed(string $kind): ?BackupRun
    {
        $runs = fn (string $status) => BackupRun::query()->where('kind', $kind)->where('source', 'command')->where('status', $status);
        $failed = $runs('failed')->orderByDesc('started_at')->first();

        return $failed === null || $runs('ok')->where('started_at', '>=', $failed->started_at)->exists() ? null : $failed;
    }

    // -------------------------------------------------------------- inside

    /**
     * One run: its row, its files that must not be left behind, and whatever goes wrong as a code.
     *
     * @param  Closure(BackupRun, string): array<string, mixed>  $make  writes the file and gives what else the row keeps
     */
    private static function guarded(string $kind, ?User $by, Closure $make): array
    {
        $at = now('Asia/Dhaka');
        $label = $kind.'-'.$at->format('Y-m-d-Hi');
        for ($n = 2; BackupRun::query()->where('backup_label', $label)->exists(); $n++) {
            $label = $kind.'-'.$at->format('Y-m-d-Hi').'-'.$n;
        }

        $run = BackupRuns::start($kind, $label, 'command', (string) HealthSettings::get('backup_location_label'));
        $by && $run->forceFill(['recorded_by' => $by->getKey()])->save();
        $part = null;
        $mask = umask(0077);

        try {
            $key = BackupCrypt::key();
            $dir = BackupStore::dir();
            $name = $label.($kind === 'base' ? '.dump' : '.tar');
            $part = $dir.'/'.$name.'.part';
            $more = $make($run, $part);

            if ($key !== null) {
                $inside = hash_file('sha256', $part);
                BackupCrypt::lock($part, $part.'.enc', $key);
                hash_equals((string) $inside, BackupCrypt::hashInside($part.'.enc')) || throw new BackupException('broken');
                rename($part.'.enc', $part);
                $name .= '.enc';
            }

            chmod($part, 0600);
            clearstatcache();
            $size = (int) filesize($part);
            $sum = hash_file('sha256', $part) ?: null;
            rename($part, $dir.'/'.$name) || throw new BackupException('folder');
            $run->forceFill($more + ['file_name' => $name, 'encrypted' => $key !== null]);
            BackupRuns::finish($run, 'ok', $size, $sum);

            return ['status' => 'ok', 'run_id' => (string) $run->getKey()];
        } catch (Throwable $e) {
            $code = $e instanceof BackupException ? $e->reason : 'command_error';
            // Whole, but its row could not be written: a file nobody knows of would lie there for ever.
            isset($size) && is_file($dir.'/'.$name) && unlink($dir.'/'.$name);
            $run->refresh();
            BackupRuns::finish($run, 'failed', null, null, $code);
            BackupTools::log('backup failed', ['kind' => 'job', 'job' => 'backup.'.$kind, 'code' => $code, 'error_class' => $e::class]);

            return ['status' => 'failed', 'run_id' => (string) $run->getKey(), 'error_code' => $code, 'detail' => $e instanceof BackupException ? $e->detail : $e::class];
        } finally {
            umask($mask);
            $part !== null && self::sweep(glob($part.'*') ?: []);
        }
    }

    /** What a run that was cut off left behind (the server was switched off): we hold the lock, so nothing here still runs. */
    private static function tidy(): void
    {
        BackupRun::query()->where('source', 'command')->where('status', 'running')->get()->each(fn (BackupRun $r) => BackupRuns::finish($r, 'failed', null, null, 'stopped'));

        try {
            self::sweep(glob(BackupStore::dir().'/{base,files}-*.part*', defined('GLOB_BRACE') ? GLOB_BRACE : 0) ?: []);
        } catch (BackupException) {
            // The run itself says it.
        }
    }

    /** @param list<string> $paths of our own folder only */
    private static function sweep(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_dir($path)) {
                array_map(unlink(...), glob($path.'/*') ?: []);
                rmdir($path);
            } else {
                unlink($path);
            }
        }
    }

    /**
     * Writes hisab-files.txt (every file there is, with its size) and "list" (those that go into this copy).
     *
     * @return array{0: int, 1: int, 2: int} all files, and bytes and number of those that go in
     */
    private static function list(string $tmp, int $since): array
    {
        $root = storage_path('app');
        $skip = array_map(fn ($p) => trim((string) $p, '/').'/', (array) HealthSettings::get('backup.skip_paths'));
        $own = realpath(BackupStore::dir()).'/';
        $names = fopen($tmp.'/hisab-files.txt', 'wb');
        $list = fopen($tmp.'/list', 'wb');
        [$all, $bytes, $count] = [0, 0, 0];

        foreach (['private', 'public'] as $top) {
            if (! is_dir($root.'/'.$top)) {
                continue;
            }

            $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root.'/'.$top, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $f) use ($root, $skip, $own) {
                    $path = strtr(substr($f->getPathname(), strlen($root) + 1), '\\', '/');

                    return ! $f->isLink() && $f->getFilename() !== '.gitignore' && ! in_array($path.'/', $skip, true) && realpath($f->getPathname()).'/' !== $own;
                }));

            foreach ($files as $file) {
                try {
                    [$size, $time] = [$file->getSize(), max($file->getMTime(), $file->getCTime())];
                } catch (\RuntimeException) {
                    continue;   // Deleted a moment ago.
                }

                // A copy that leaves out what this user may not read would only look whole.
                $file->isReadable() || ! file_exists($file->getPathname()) || throw new BackupException('files_rights');
                $path = strtr(substr($file->getPathname(), strlen($root) + 1), '\\', '/');
                $all++;
                fwrite($names, $size."\t".$path."\n");

                if ($time >= $since) {
                    $count++;
                    $bytes += $size;
                    fwrite($list, $path."\0");
                }
            }
        }

        fclose($names);
        fclose($list);

        return [$all, $bytes, $count];
    }

    /** While it is locked there are two of it for a moment. */
    private static function copies(): int
    {
        return BackupCrypt::state() === 'ok' ? 2 : 1;
    }

    /** @return ?list<string> */
    private static function ownCommand(): ?array
    {
        $command = HealthSettings::get('backup_command');

        return is_array($command) && $command !== [] ? array_values($command) : null;
    }
}
