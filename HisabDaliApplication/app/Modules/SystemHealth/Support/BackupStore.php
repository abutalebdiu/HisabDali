<?php

namespace App\Modules\SystemHealth\Support;

use App\Modules\SystemHealth\Models\BackupRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * M26.02 Where the server's own backups lie: the folder on this server, the
 * second place, room on the disk, and which old copies go (BR-M26.02-03).
 * Added by hand (batch 49).
 *
 * The second place is a disk of config/filesystems named in
 * HISAB_BACKUP_DISK. It counts only when it really is another place: a
 * folder on the same disk of the same server is refused, and so is a mounted
 * folder that is not there (else the copies would quietly land on this
 * disk). To a storage service of another company nothing goes unlocked.
 */
final class BackupStore
{
    /** The folder on this server, made when it is missing; nobody but the server's user may look in. */
    public static function dir(): string
    {
        $dir = self::folder();

        if (self::openToAll($dir)) {
            throw new BackupException('folder_public');
        }

        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new BackupException('folder');
        }

        return is_writable($dir) ? $dir : throw new BackupException('folder');
    }

    /** What the settings say, not looked at: a page must open too when the folder is out of its reach. */
    private static function folder(): string
    {
        $set = rtrim((string) HealthSettings::get('backup_dir'), '/\\');

        return preg_match('#^(/|[A-Za-z]:)#', $set) === 1 ? $set : storage_path('app/'.trim($set, '/'));
    }

    /** Would the web server hand out what lies there? The folder itself may not be made yet. */
    private static function openToAll(string $dir): bool
    {
        while (! is_dir($dir) && dirname($dir) !== $dir) {
            $dir = dirname($dir);
        }

        return array_filter([public_path(), storage_path('app/public')], fn ($web) => is_dir($web) && str_starts_with(realpath($dir).'/', realpath($web).'/')) !== [];
    }

    public static function path(BackupRun $run): ?string
    {
        // Only a plain name: no row can point outside the folder.
        return $run->file_name !== null && basename($run->file_name) === $run->file_name ? self::dir().'/'.$run->file_name : null;
    }

    public static function here(BackupRun $run): bool
    {
        $path = self::path($run);

        return $path !== null && is_file($path) && filesize($path) === $run->size_bytes;
    }

    /** Stops a backup that would fill the disk. */
    public static function needRoom(int $bytes): void
    {
        $free = @disk_free_space(self::dir());

        if ($free !== false && $free < $bytes + (int) HealthSettings::get('backup.free_mb') * 1048576) {
            throw new BackupException('no_space');
        }
    }

    /** The second place: its disk, and what is wrong with it (null = ready). @return array{disk: ?string, problem: ?string} */
    public static function far(): array
    {
        $name = trim((string) HealthSettings::get('backup.far_disk'));

        if ($name === '') {
            return ['disk' => null, 'problem' => 'far_none'];
        }

        $disk = (array) config('filesystems.disks.'.$name, []);
        $problem = match (true) {
            $disk === [] => 'far_unknown',
            ($disk['visibility'] ?? null) === 'public' => 'far_public',
            ($disk['driver'] ?? '') === 'local' => self::mounted((string) ($disk['root'] ?? '')),
            BackupCrypt::state() !== 'ok' => 'far_needs_key',
            default => null,
        };

        return ['disk' => $name, 'problem' => $problem];
    }

    /** Copies what is not there yet: tonight's files, and those of nights when the second place did not answer. */
    public static function copyWaiting(): void
    {
        $far = self::far();
        if ($far['disk'] === null) {
            return;
        }

        // Files from before there was a key stay here: to another company nothing goes unlocked.
        $company = config('filesystems.disks.'.$far['disk'].'.driver') !== 'local';
        $runs = self::own()->whereNull('far_at')->when($company && $far['problem'] === null, fn ($q) => $q->where('encrypted', true))->orderByDesc('started_at')->limit(10)->get()->filter(self::here(...));

        foreach ($runs as $run) {
            $problem = $far['problem'];
            // On a mounted folder the copies are nobody else's business either.
            $mask = umask(0077);

            try {
                $problem === null && self::copy($run, $far['disk']);
            } catch (BackupException $e) {
                $problem = $e->reason;
            } catch (Throwable $e) {
                // A storage service needs its own package (league/flysystem-aws-s3-v3, -sftp-v3).
                $problem = str_contains($e::class.$e->getMessage(), 'not found') || $e instanceof \Error ? 'far_package' : 'far_away';
            } finally {
                umask($mask);
            }

            $run->forceFill($problem === null ? ['far_disk' => $far['disk'], 'far_at' => now(), 'far_error' => null] : ['far_error' => $problem])->save();
            if ($problem !== null) {
                BackupTools::log('backup.copy failed', ['kind' => 'job', 'code' => $problem]);

                return;
            }
        }
    }

    /** Brings a file back from the second place into $to. */
    public static function fetch(BackupRun $run, string $to): void
    {
        $in = $run->far_disk !== null && $run->far_at !== null ? Storage::disk($run->far_disk)->readStream(self::farPath($run)) : null;
        $out = is_resource($in) ? @fopen($to, 'xb') : false;

        if (! is_resource($in) || $out === false || stream_copy_to_stream($in, $out) !== $run->size_bytes) {
            throw new BackupException('file_gone');
        }

        fclose($in);
        fclose($out);
        chmod($to, 0600);
    }

    /** Takes away copies past their days; called only after a good backup. The newest good one of each kind always stays. @return int how many went */
    public static function prune(): int
    {
        $gone = 0;

        foreach (['base', 'files'] as $kind) {
            $runs = self::own()->where('kind', $kind)->orderByDesc('finished_at')->get();
            $keep = self::keep($kind, $runs);

            foreach ($runs as $run) {
                if (! in_array($run->getKey(), $keep, true) && self::remove($run)) {
                    $gone++;
                }
            }
        }

        return $gone;
    }

    /** Good runs of the built-in backup whose file was not taken away. */
    public static function own(): \Illuminate\Database\Eloquent\Builder
    {
        return BackupRun::query()->where('source', 'command')->where('status', 'ok')->whereNotNull('file_name')->whereNull('removed_at');
    }

    /** @param Collection<int, BackupRun> $runs newest first @return list<string> ids that stay */
    private static function keep(string $kind, Collection $runs): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $day = fn (BackupRun $r) => $r->started_at->toImmutable()->setTimezone('Asia/Dhaka');
        $rule = (array) HealthSettings::get('backup.keep');
        $daily = max(1, (int) ($kind === 'files' ? HealthSettings::get('backup.files_keep_days') : ($rule['daily'] ?? 35)));

        // The newest of every day; of a week and of a month the first one there is, so that it is the same one every night.
        $keep = $runs->filter(fn ($r) => $day($r)->gte($today->subDays($daily - 1)))->unique(fn ($r) => $day($r)->toDateString())->pluck('id')->all();
        if ($kind === 'base') {
            $first = $runs->reverse();
            $keep = [...$keep,
                ...$first->filter(fn ($r) => $day($r)->gt($today->subWeeks((int) ($rule['weekly'] ?? 0))) && (int) ($rule['weekly'] ?? 0) > 0)->unique(fn ($r) => $day($r)->format('o-W'))->pluck('id')->all(),
                ...$first->filter(fn ($r) => $day($r)->gt($today->subMonthsNoOverflow((int) ($rule['monthly'] ?? 0))) && (int) ($rule['monthly'] ?? 0) > 0)->unique(fn ($r) => $day($r)->format('Y-m'))->pluck('id')->all(),
            ];
        }

        // Never the last good one: the newest, and the newest whose file is really there.
        $keep[] = $runs->first()?->getKey();
        $keep[] = $runs->first(self::here(...))?->getKey();

        // A smaller copy of the files is worth nothing without the full one it belongs to.
        $keep = [...$keep, ...$runs->whereIn('id', $keep)->pluck('full_run_id')->all()];

        return array_values(array_unique(array_filter($keep)));
    }

    private static function remove(BackupRun $run): bool
    {
        $path = self::path($run);

        try {
            $here = $path === null || ! is_file($path) || @unlink($path);
            $far = $run->far_at === null || $run->far_disk === null || ! Storage::disk($run->far_disk)->exists(self::farPath($run)) || Storage::disk($run->far_disk)->delete(self::farPath($run));
        } catch (Throwable) {
            return false;   // Tried again tomorrow.
        }

        return $here && $far && $run->forceFill(['removed_at' => now()])->save();
    }

    private static function copy(BackupRun $run, string $disk): void
    {
        $to = Storage::disk($disk);
        $in = fopen((string) self::path($run), 'rb');

        try {
            $ok = $to->writeStream(self::farPath($run), $in);
        } finally {
            is_resource($in) && fclose($in);
        }

        if ($ok === false) {
            throw new BackupException('far_away');
        }
        if ($to->size(self::farPath($run)) !== $run->size_bytes) {
            $to->delete(self::farPath($run));

            throw new BackupException('far_size');
        }
    }

    private static function farPath(BackupRun $run): string
    {
        return trim((string) HealthSettings::get('backup.far_dir'), '/').'/'.$run->file_name;
    }

    private static function mounted(string $root): ?string
    {
        if ($root === '' || ! is_dir($root)) {
            return 'far_not_there';
        }
        if (self::openToAll($root)) {
            return 'far_public';
        }

        for ($here = self::folder(); ! is_dir($here) && dirname($here) !== $here;) {
            $here = dirname($here);
        }

        // Also not the disk of the system itself: there lies the empty folder of a disk that is not mounted just now.
        return in_array(stat($root)['dev'] ?? null, [stat($here)['dev'] ?? null, ...(DIRECTORY_SEPARATOR === '/' ? [stat('/')['dev'] ?? null] : [])], true) ? 'far_same_disk' : null;
    }
}
