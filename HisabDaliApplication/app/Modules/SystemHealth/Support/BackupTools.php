<?php

namespace App\Modules\SystemHealth\Support;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;
use Throwable;

/**
 * M26.02 The programs a backup needs: pg_dump and pg_restore of PostgreSQL,
 * not older than the server, and tar; and how they reach the database.
 * Added by hand (batch 49).
 *
 * Password: only as the PGPASSWORD environment variable of that one process,
 * never in the command line, a table or a log. A program's own words are
 * turned into a short code (error()); the words go nowhere but the console.
 */
final class BackupTools
{
    /** Where PostgreSQL puts its programs when they are not on the PATH. */
    private const PLACES = ['/usr/lib/postgresql/*/bin', '/usr/pgsql-*/bin', '/opt/homebrew/opt/postgresql@*/bin', 'C:/Program Files/PostgreSQL/*/bin'];

    /** The settings of the database that is backed up, DB_URL taken apart. @return array<string, mixed> */
    public static function connection(): array
    {
        $c = (new ConfigurationUrlParser)->parseConfiguration((array) config('database.connections.'.HealthSettings::get('backup_connection'), []));

        return ($c['driver'] ?? '') === 'pgsql' ? $c : throw new BackupException('not_pgsql');
    }

    /** PG* variables for one process. @return array<string, string> */
    public static function env(?string $database = null): array
    {
        $c = self::connection();

        return array_filter([
            'PGHOST' => (string) ($c['host'] ?? ''),
            'PGPORT' => (string) ($c['port'] ?? ''),
            'PGDATABASE' => $database ?? (string) ($c['database'] ?? ''),
            'PGUSER' => (string) ($c['username'] ?? ''),
            'PGPASSWORD' => (string) ($c['password'] ?? ''),
            'PGSSLMODE' => (string) ($c['sslmode'] ?? ''),
        ], fn ($v) => $v !== '');
    }

    /** Opens a connection of its own beside the application's, so nothing here lies in a transaction of a page or a test. */
    public static function open(string $name, ?string $database = null): \Illuminate\Database\Connection
    {
        $c = self::connection();
        unset($c['url']);
        config(['database.connections.'.$name => ['database' => $database ?? $c['database']] + $c]);
        DB::purge($name);

        return DB::connection($name);
    }

    public static function close(string $name): void
    {
        DB::purge($name);
        config(['database.connections.'.$name => null]);
    }

    /** The first pg_dump or pg_restore that is not older than the server. A path given in the settings goes first. */
    public static function pg(string $program, int $server): string
    {
        $old = null;

        foreach (self::candidates($program) as $path) {
            $major = self::major($path);
            if ($major === null) {
                continue;
            }
            if ($major >= $server) {
                return $path;
            }
            $old = $major;
        }

        throw new BackupException($old === null ? 'tool_missing' : 'tool_too_old', $program.($old === null ? '' : ' '.$old.' < '.$server));
    }

    public static function tar(): string
    {
        return ((string) HealthSettings::get('backup.tar')) ?: ((new ExecutableFinder)->find('tar') ?? throw new BackupException('tar_missing'));
    }

    /** The server's main version: 17. */
    public static function server(\Illuminate\Database\Connection $db): int
    {
        return intdiv((int) $db->selectOne("SELECT current_setting('server_version_num') AS v")->v, 10000);
    }

    /** Runs one program. @param list<string> $command @param array<string, string> $env @param iterable<string>|null $input */
    public static function run(array $command, array $env = [], ?iterable $input = null): ProcessResult
    {
        $process = Process::timeout((int) HealthSettings::get('backup_timeout_seconds'))->env($env + ['LC_ALL' => 'C']);

        return ($input === null ? $process : $process->input($input))->run($command);
    }

    /** One line in the log. On a full disk, or in a log file of another user, it cannot be written: the night goes on all the same. @param array<string, mixed> $context */
    public static function log(string $message, array $context): void
    {
        try {
            HealthLog::channel((string) HealthSettings::get('log_channel'))->error($message, $context);
        } catch (Throwable) {
            // The row of the run says it too.
        }
    }

    /** What a program that stopped wanted to say, as a code. */
    public static function error(ProcessResult $result): BackupException
    {
        $said = $result->errorOutput();
        $code = match (true) {
            preg_match('/No space left|disk full|could not extend file/i', $said) === 1 => 'no_space',
            preg_match('/password authentication failed|no password supplied|role ".*" does not exist/i', $said) === 1 => 'db_login',
            preg_match('/server version mismatch/i', $said) === 1 => 'tool_too_old',
            preg_match('/could not connect|connection to server|Connection refused/i', $said) === 1 => 'db_away',
            preg_match('/permission denied for|must be owner/i', $said) === 1 => 'db_rights',
            default => 'exit_'.(int) $result->exitCode(),
        };

        return new BackupException($code, LogContext::scrub(mb_substr(trim($said), 0, 600)));
    }

    /** @return list<string> */
    private static function candidates(string $program): array
    {
        $set = (string) HealthSettings::get('backup.'.$program);
        $found = [];

        foreach (self::PLACES as $place) {
            $here = glob($place.'/'.$program.(DIRECTORY_SEPARATOR === '\\' ? '.exe' : '')) ?: [];
            rsort($here, SORT_NATURAL);
            array_push($found, ...$here);
        }

        return array_values(array_unique(array_filter([$set, $set === '' ? (string) (new ExecutableFinder)->find($program) : '', ...($set === '' ? $found : [])])));
    }

    private static function major(string $path): ?int
    {
        try {
            $result = Process::timeout(20)->run([$path, '--version']);
        } catch (Throwable) {
            return null;
        }

        return $result->successful() && preg_match('/\(PostgreSQL\)\s+(\d+)/', $result->output(), $m) === 1 ? (int) $m[1] : null;
    }
}
