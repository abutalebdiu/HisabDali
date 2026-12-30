<?php

namespace App\Modules\SystemHealth\Support;

use App\Modules\SystemHealth\Models\BackupRun;
use App\Modules\SystemHealth\Models\RestoreTest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * M26.02 A real restore test on this server (hisab:backup-restore-test):
 * takes the newest good backup, brings it back into a NEW database, looks at
 * it (RestoreChecks, BR-M26.02-06), writes the restore_tests row and ALWAYS
 * drops that database again. Added by hand (batch 49).
 *
 * Which database may be dropped: only one whose name has the fixed shape
 * hisab_restore_test_<day>_<12 letters of chance>, that is not the database
 * of any connection of this application, and that this class made itself (in
 * this run, or in one that was cut off: such a database carries our mark as
 * its comment). The name is never taken from the settings, a form or a file.
 *
 * The test costs time and room on the server, and the database user needs
 * the right to make a database, so the monthly one is off until
 * HISAB_RESTORE_TEST is set. By hand it runs at any time, from the console.
 */
final class RestoreRun
{
    public const PREFIX = 'hisab_restore_test_';

    private const SHAPE = '/\Ahisab_restore_test_[0-9]{8}_[0-9a-f]{12}\z/';

    /** Our own connection to the application's database, and the one to the restored one. */
    private const HOME = 'hisab_restore_home';

    private const THERE = 'hisab_restore_there';

    /** The monthly one: first Sunday of the month (Asia/Dhaka), when it is switched on. */
    public static function due(): bool
    {
        $today = now('Asia/Dhaka');

        return filter_var(HealthSettings::get('backup.restore_test'), FILTER_VALIDATE_BOOL) && $today->isSunday() && $today->day <= 7;
    }

    /**
     * @param  ?string  $label  id or name of a run; null: the newest good one
     * @return array{status: string, error_code?: string, detail?: string, test?: RestoreTest}
     */
    public static function run(?string $label = null): array
    {
        $lock = Cache::lock('backup:restore_test', max(1, (int) HealthSettings::get('backup.lock_hours')) * 3600);
        if (! $lock->get()) {
            return ['status' => 'busy'];
        }

        try {
            return self::test($label);
        } finally {
            $lock->release();
        }
    }

    /**
     * What a test left that was cut off (the server was switched off): its database and its folder. Every nightly
     * backup calls it: a whole copy of everybody's data does not stand there until the next test, a month later.
     */
    public static function clear(): void
    {
        $lock = Cache::lock('backup:restore_test', 600);
        if (! $lock->get()) {
            return;   // One is running.
        }

        try {
            array_map(self::sweep(...), glob(BackupStore::dir().'/restore-*', GLOB_ONLYDIR) ?: []);
            self::clean(BackupTools::open(self::HOME));
        } catch (Throwable) {
            // Never a reason to make no backup; the next test tries again.
        } finally {
            BackupTools::close(self::HOME);
            $lock->release();
        }
    }

    /** May this database be dropped by us? By its name alone; that we made it is looked at beside this. */
    public static function mayDrop(string $name): bool
    {
        $ours = array_map(function ($c) {
            $c = (new ConfigurationUrlParser)->parseConfiguration((array) $c);

            return is_string($c['database'] ?? null) ? strtolower($c['database']) : '';
        }, array_diff_key((array) config('database.connections'), [self::THERE => 1]));

        return preg_match(self::SHAPE, $name) === 1 && ! in_array(strtolower($name), $ours, true);
    }

    // -------------------------------------------------------------- inside

    private static function test(?string $label): array
    {
        $run = self::choose($label);
        if ($run === null) {
            return ['status' => 'failed', 'error_code' => 'no_backup'];
        }

        // A test that was cut off (the server was switched off) never got its result: we hold the lock, so none still runs.
        $cut = RestoreTest::query()->where('kind', 'monthly_auto')->where('environment', 'isolated')->where('status', RestoreTest::RUNNING)->whereNull('recorded_by')->get();
        $cut->each(fn (RestoreTest $t) => RestoreTests::complete($t, ['stopped' => true, 'checks' => []]));

        $started = CarbonImmutable::now();
        $test = RestoreTests::record([
            'kind' => 'monthly_auto', 'environment' => 'isolated', 'backup_label' => $run->backup_label,
            'restore_point' => $run->started_at->toImmutable(), 'started_at' => $started, 'checks' => [],
        ]);

        $checks = [];
        $ready = $served = null;
        $problem = $made = $home = null;
        $tmp = null;
        $gone = true;

        try {
            array_map(self::sweep(...), glob(BackupStore::dir().'/restore-*', GLOB_ONLYDIR) ?: []);
            $tmp = BackupStore::dir().'/restore-'.Str::lower(Str::random(12));
            mkdir($tmp, 0700);
            $home = BackupTools::open(self::HOME);
            self::clean($home) && $cut->each(fn (RestoreTest $t) => RestoreTests::markDestroyed($t, null));

            $file = self::bring($run, $tmp);
            $restore = BackupTools::pg('pg_restore', BackupTools::server($home));
            // Our file is packed; what comes out of it takes about as much room as the database takes now.
            BackupStore::needRoom((int) $home->selectOne('SELECT pg_database_size(current_database()) AS n')->n);

            $made = self::make($home);
            $result = BackupTools::run([$restore, '--no-password', '--no-owner', '--no-privileges', '--exit-on-error', '--dbname='.$made], BackupTools::env($made), BackupCrypt::read($file));
            $result->successful() || throw BackupTools::error($result);
            $ready = CarbonImmutable::now();

            $there = BackupTools::open(self::THERE, $made);
            $there->statement('SET default_transaction_read_only = on');
            $facts = (array) $run->facts;
            $checks['restore_completed'] = [true, RestoreChecks::say('restored', ['size' => BackupRun::size((int) $run->size_bytes)])];

            foreach ([
                'keys_available' => fn () => RestoreChecks::keys($there),
                'ledger_balanced' => fn () => RestoreChecks::ledger($there),
                'party_balances' => fn () => RestoreChecks::parties($there),
                'stock_balances' => fn () => RestoreChecks::stock($there),
                'row_counts' => fn () => RestoreChecks::rowCounts($there, $facts),
                'audit_digest' => fn () => RestoreChecks::audit($there, $facts),
                'files_sample' => fn () => RestoreChecks::files($there, self::taker($run, $tmp)),
                'app_smoke' => fn () => RestoreChecks::smoke(self::THERE),
            ] as $key => $look) {
                try {
                    $checks[$key] = $look();
                } catch (Throwable $e) {
                    $checks[$key] = [false, RestoreChecks::say('check_broke', ['why' => $e instanceof BackupException ? BackupException::words($e->reason) : class_basename($e)])];
                }
            }

            $served = CarbonImmutable::now();
        } catch (Throwable $e) {
            $problem = $e instanceof BackupException ? $e : new BackupException('command_error', $e::class);
            $checks['restore_completed'] = [false, (string) __('backup_jobs.errors.'.(trans()->has('backup_jobs.errors.'.$problem->reason) ? $problem->reason : 'command_error'), [], 'bn')];
        } finally {
            BackupTools::close(self::THERE);
            $gone = $made === null || self::drop($home, $made);
            $home !== null && BackupTools::close(self::HOME);
            $tmp !== null && self::sweep($tmp);
        }

        $test = RestoreTests::complete($test, [
            'data_ready_at' => $ready, 'service_ready_at' => $served,
            'checks' => array_map(fn (array $c) => ['result' => $c[0] ? 'pass' : 'fail', 'note' => $c[1]], $checks) + array_fill_keys(RestoreTests::CHECKS, ['result' => 'not_run', 'note' => RestoreChecks::say('not_reached')]),
            'notes' => self::note($run, $gone),
        ]);
        $gone && RestoreTests::markDestroyed($test, null);

        return ['status' => $test->status, 'test' => $test] + ($problem === null ? [] : ['error_code' => $problem->reason, 'detail' => $problem->detail]) + ($gone ? [] : ['left' => $made]);
    }

    private static function choose(?string $label): ?BackupRun
    {
        $runs = BackupStore::own()->where('kind', 'base');

        if ($label !== null) {
            return Str::isUuid($label) ? $runs->find($label) : $runs->where('backup_label', $label)->first();
        }

        return $runs->orderByDesc('finished_at')->limit(20)->get()->first(fn (BackupRun $r) => BackupStore::here($r) || $r->far_at !== null);
    }

    /** The file of a run, from this server or from the second place, and only when it is unchanged. */
    private static function bring(BackupRun $run, string $tmp): string
    {
        $path = (string) BackupStore::path($run);

        if (! BackupStore::here($run)) {
            BackupStore::fetch($run, $path = $tmp.'/'.$run->file_name);
        }

        return hash_file('sha256', $path) === $run->checksum ? $path : throw new BackupException('broken');
    }

    /** Brings some papers out of the copies of the files that belong to this backup; null when there is none. @return ?callable(list<string>): string */
    private static function taker(BackupRun $base, string $tmp): ?callable
    {
        $of = fn () => BackupStore::own()->where('kind', 'files');
        $run = $of()->where('started_at', '>=', $base->started_at)->orderBy('started_at')->first() ?? $of()->orderByDesc('started_at')->first();

        return $run === null ? null : function (array $names) use ($run, $tmp): string {
            $dir = $tmp.'/files';
            mkdir($dir, 0700);

            // First the full one, then the smaller one over it: just as somebody does it by hand.
            foreach (array_filter([$run->full, $run]) as $one) {
                file_put_contents($tmp.'/names', implode("\0", $names)."\0");
                BackupTools::run([BackupTools::tar(), '--extract', '--file=-', '--directory='.$dir, '--null', '--files-from='.$tmp.'/names'], [], BackupCrypt::read(self::bring($one, $tmp)));
                // Names it does not find make tar complain; what counts is what came out.
            }

            return $dir;
        };
    }

    private static function make(Connection $home): string
    {
        $may = $home->selectOne('SELECT (rolcreatedb OR rolsuper) AS ok FROM pg_roles WHERE rolname = current_user');
        if (! ($may->ok ?? false)) {
            throw new BackupException('no_createdb');
        }

        $name = self::PREFIX.now('Asia/Dhaka')->format('Ymd').'_'.bin2hex(random_bytes(6));
        self::mayDrop($name) || throw new BackupException('command_error');
        // Letters and their order as in the real one: a server whose own default is another (SQL_ASCII) counts Bangla letters as three.
        $as = $home->selectOne('SELECT pg_encoding_to_char(encoding) AS e, datcollate AS c, datctype AS t FROM pg_database WHERE datname = current_database()');
        [$encoding, $collate, $ctype] = array_map(fn ($v) => $home->getPdo()->quote((string) $v), [$as->e, $as->c, $as->t]);
        // Fails when the name exists: then it is not ours and is not dropped either.
        $home->statement('CREATE DATABASE "'.$name.'" TEMPLATE template0 ENCODING '.$encoding.' LC_COLLATE '.$collate.' LC_CTYPE '.$ctype);

        try {
            $home->statement('COMMENT ON DATABASE "'.$name.'" IS \''.self::mark().'\'');
        } catch (Throwable $e) {
            // Without our mark no later test would find it.
            self::drop($home, $name);

            throw $e;
        }

        return $name;
    }

    /** Drops a database this class made. @return bool is it gone */
    private static function drop(Connection $home, string $name): bool
    {
        if (! self::mayDrop($name)) {
            return false;
        }

        try {
            if ($home->selectOne('SELECT current_database() AS d')->d === $name) {
                return false;
            }
            $home->statement('DROP DATABASE IF EXISTS "'.$name.'" WITH (FORCE)');
        } catch (Throwable $e) {
            BackupTools::log('restore test database left', ['kind' => 'job', 'job' => 'backup.restore_test', 'database' => $name, 'error_class' => $e::class]);

            return false;
        }

        return true;
    }

    /** Databases of a test that was cut off (the server was switched off): only those with our mark. @return bool are all of them gone */
    private static function clean(Connection $home): bool
    {
        $gone = true;
        foreach ($home->select("SELECT datname AS name FROM pg_database WHERE starts_with(datname, ?) AND shobj_description(oid, 'pg_database') = ?", [self::PREFIX, self::mark()]) as $row) {
            $gone = self::drop($home, (string) $row->name) && $gone;
        }

        return $gone;
    }

    /** Two installations on one database server never drop each other's. Not the folder of the software: that changes with every new version. */
    private static function mark(): string
    {
        return 'hisabdali restore test '.substr(hash_hmac('sha256', (string) (BackupTools::connection()['database'] ?? ''), (string) config('app.key')), 0, 24);
    }

    private static function note(BackupRun $run, bool $gone): string
    {
        $newest = $run->facts['newest'] ?? null;
        $lines = [RestoreChecks::say($newest === null ? 'newest_none' : 'newest', ['hours' => $newest === null ? 0 : max(0, (int) CarbonImmutable::parse($newest, 'UTC')->diffInHours($run->started_at))])];
        $gone || $lines[] = RestoreChecks::say('db_left');

        return implode("\n", $lines);
    }

    /** Our own folder of this test, with everything in it. */
    private static function sweep(string $dir): void
    {
        if (! str_starts_with(basename($dir), 'restore-') || ! is_dir($dir)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() && ! $file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($dir);
    }
}
