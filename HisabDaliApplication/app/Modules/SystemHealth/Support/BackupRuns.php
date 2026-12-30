<?php

namespace App\Modules\SystemHealth\Support;

use App\Models\User;
use App\Modules\SystemHealth\Models\BackupRun;
use Carbon\CarbonImmutable;

/**
 * M26.02 The record of backups (backup_runs). Added by hand.
 *
 * Since batch 49 the server makes a backup by itself every night: Backups
 * makes it, this class writes the row. Where the hosting makes them instead
 * (WAL archiving and base backups of a managed PostgreSQL service, OI-140),
 * its reports go through record():
 *
 *  - record(): one finished row from a hosting report or a hand entry;
 *  - start() / finish(): a running row, finished later;
 *  - runCommand(): one backup of the database, when that is on;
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
     * One backup of the database now, when the nightly one is on (console and scheduler only; never from a web
     * request). The whole night, with the files, the second place and the keeping rule, is Backups::run().
     *
     * @return array{status: string, run_id?: string, error_code?: string}
     */
    public static function runCommand(): array
    {
        return Backups::on() ? Backups::database() : ['status' => 'disabled'];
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
}
