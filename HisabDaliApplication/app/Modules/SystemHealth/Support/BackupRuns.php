<?php

namespace App\Modules\SystemHealth\Support;

use App\Models\User;
use App\Modules\SystemHealth\Models\BackupRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Process;

/**
 * M26.02 The record of backups (backup_runs) and the stand-in backup
 * command. Added by hand.
 *
 * The backup itself is a duty of the hosting (OI-03, OI-140): WAL archiving
 * and the nightly base backup of a managed PostgreSQL service, or pg_dump /
 * pgBackRest on a server the team runs. This class only RECORDS what was
 * done, so backup.check and PG-D23 can show its age, size and checksum:
 *
 *  - record(): one finished row from a hosting report (artisan
 *    "hisab:backup-record", SHARED CHANGES) or a hand entry;
 *  - start() / finish(): a running row, finished later;
 *  - runCommand(): the console-callable stand-in that WOULD run pg_dump
 *    through the configured command. The command is NULL by default
 *    (config hisabdali.system_health.backup_command), so on this server
 *    nothing runs and the method returns status "disabled" without writing
 *    a row. When configured, the database password is passed only as the
 *    PGPASSWORD environment variable of that one process: it is never in
 *    the command line, a table or a log. The command's output is not kept
 *    (it may name hosts); a failure keeps only "exit_<code>".
 *  - status(): ages of the last good base backup and WAL archive (RPO).
 *
 * Labels are names only: anything that looks like an address with a
 * scheme or a "password=…" pair is removed before saving.
 */
final class BackupRuns
{
    public static function record(array $data, ?User $by = null): BackupRun
    {
        $run = new BackupRun;
        $run->forceFill(self::clean($data) + ['recorded_by' => $by?->getKey()])->save();

        return $run;
    }

    public static function start(string $kind, string $label, string $source = 'command', ?string $location = null): BackupRun
    {
        return self::record(['kind' => $kind, 'status' => 'running', 'backup_label' => $label, 'location_label' => $location, 'source' => $source, 'started_at' => now()]);
    }

    public static function finish(BackupRun $run, string $status, ?int $sizeBytes = null, ?string $checksum = null, ?string $errorCode = null): BackupRun
    {
        $clean = self::clean([
            'kind' => $run->kind, 'status' => $status, 'backup_label' => $run->backup_label, 'source' => $run->source,
            'started_at' => $run->started_at, 'finished_at' => now(), 'size_bytes' => $sizeBytes, 'checksum' => $checksum, 'error_code' => $errorCode,
        ]);
        $run->forceFill(array_intersect_key($clean, array_flip(['status', 'finished_at', 'size_bytes', 'checksum', 'error_code'])))->save();

        return $run;
    }

    /**
     * Run the configured backup command once (console only; never from a web request).
     *
     * @return array{status: string, run_id?: string, error_code?: string}
     */
    public static function runCommand(): array
    {
        $command = HealthSettings::get('backup_command');

        if (! is_array($command) || $command === []) {
            return ['status' => 'disabled'];
        }

        $label = 'base-'.now('Asia/Dhaka')->format('Y-m-d-Hi');
        $dir = storage_path('app/'.trim((string) HealthSettings::get('backup_dir'), '/'));
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $file = $dir.'/'.$label.'.dump';

        $run = self::start('base', $label, 'command', (string) HealthSettings::get('backup_location_label'));
        $args = array_map(fn ($part) => str_replace('{file}', $file, (string) $part), $command);

        try {
            $result = Process::timeout((int) HealthSettings::get('backup_timeout_seconds'))
                ->env(self::databaseEnv())
                ->run($args);
        } catch (\Throwable) {
            self::finish($run, 'failed', null, null, 'command_error');

            return ['status' => 'failed', 'run_id' => (string) $run->getKey(), 'error_code' => 'command_error'];
        }

        if (! $result->successful() || ! is_file($file)) {
            $code = 'exit_'.(int) $result->exitCode();
            self::finish($run, 'failed', null, null, $code);

            return ['status' => 'failed', 'run_id' => (string) $run->getKey(), 'error_code' => $code];
        }

        self::finish($run, 'ok', (int) filesize($file), hash_file('sha256', $file) ?: null);

        return ['status' => 'ok', 'run_id' => (string) $run->getKey()];
    }

    /**
     * Ages for backup.check, /health/ready and PG-D23.
     *
     * @return array{last_base: ?BackupRun, last_wal: ?BackupRun, base_age_s: ?int, wal_age_s: ?int, last_failed: ?BackupRun, runs: int}
     */
    public static function status(): array
    {
        $lastBase = BackupRun::query()->where('kind', 'base')->where('status', 'ok')->latest('finished_at')->first();
        $lastWal = BackupRun::query()->where('kind', 'wal')->where('status', 'ok')->latest('finished_at')->first();
        $lastFailed = BackupRun::query()->where('status', 'failed')->latest('started_at')->first();
        $age = fn (?BackupRun $run) => $run?->finished_at ? max(0, now()->getTimestamp() - $run->finished_at->getTimestamp()) : null;

        return [
            'last_base' => $lastBase,
            'last_wal' => $lastWal,
            'base_age_s' => $age($lastBase),
            'wal_age_s' => $age($lastWal),
            'last_failed' => $lastFailed,
            'runs' => BackupRun::query()->count(),
        ];
    }

    /** A label safe to keep: no address with a scheme, no user:password@, no secret pairs. */
    public static function safeLabel(?string $text, int $max = 100): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = preg_replace('#[a-z][a-z0-9+.\-]*://\S*#i', '[address]', $text) ?? '';
        $text = preg_replace('#\S+:\S+@\S+#', '[address]', $text) ?? '';
        $text = trim(LogContext::scrub($text));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /** The row's values, cleaned. */
    private static function clean(array $data): array
    {
        $kind = in_array($data['kind'] ?? null, BackupRun::KINDS, true) ? $data['kind'] : 'base';
        $status = in_array($data['status'] ?? null, BackupRun::STATUSES, true) ? $data['status'] : 'ok';
        $source = in_array($data['source'] ?? null, BackupRun::SOURCES, true) ? $data['source'] : 'hosting';
        $checksum = strtolower(trim((string) ($data['checksum'] ?? '')));
        $error = preg_replace('/[^a-z0-9_.\-]/', '', strtolower((string) ($data['error_code'] ?? ''))) ?? '';
        $started = self::time($data['started_at'] ?? null) ?? CarbonImmutable::now();
        $finished = self::time($data['finished_at'] ?? null);

        if ($status !== 'running' && $finished === null) {
            $finished = CarbonImmutable::now();
        }
        if ($finished !== null && $finished->lt($started)) {
            $finished = $started;
        }

        return [
            'kind' => $kind,
            'status' => $status,
            'backup_label' => self::safeLabel((string) ($data['backup_label'] ?? '')) ?? $kind.'-'.$started->format('Y-m-d-Hi'),
            'location_label' => self::safeLabel(isset($data['location_label']) ? (string) $data['location_label'] : null),
            'size_bytes' => isset($data['size_bytes']) && $data['size_bytes'] !== '' && $data['size_bytes'] !== null ? max(0, (int) $data['size_bytes']) : null,
            'checksum' => preg_match('/^[0-9a-f]{64}$/', $checksum) === 1 ? $checksum : null,
            'source' => $source,
            'started_at' => $started,
            'finished_at' => $finished,
            'error_code' => $error === '' ? null : mb_substr($error, 0, 60),
        ];
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** PG* variables for the backup process only. The password goes nowhere else. @return array<string, string> */
    private static function databaseEnv(): array
    {
        $c = (array) config('database.connections.'.HealthSettings::get('backup_connection'), []);

        return array_filter([
            'PGHOST' => (string) ($c['host'] ?? ''),
            'PGPORT' => (string) ($c['port'] ?? ''),
            'PGDATABASE' => (string) ($c['database'] ?? ''),
            'PGUSER' => (string) ($c['username'] ?? ''),
            'PGPASSWORD' => (string) ($c['password'] ?? ''),
        ], fn ($v) => $v !== '');
    }
}
