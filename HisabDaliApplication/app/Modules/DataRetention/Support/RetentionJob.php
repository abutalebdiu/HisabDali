<?php

namespace App\Modules\DataRetention\Support;

use App\Modules\DataRetention\Models\DataClass;
use App\Modules\DataRetention\Models\RetentionRun;
use App\Modules\DataRetention\Models\RetentionRunLine;
use App\Modules\SystemHealth\Support\AlertService;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M26.06 The job of the night (03:30 Asia/Dhaka): goes through the register
 * (Keepers), counts what is past its period, and deletes it only when a
 * super admin has switched that on (RetentionMode). Until then a run is a
 * rehearsal and removes nothing; "count now" on the page always is.
 *
 *  - Small batches, each its own short transaction with a lock timeout; a
 *    row somebody works on is skipped and waits for the next night. After
 *    limit_minutes the run stops ("partial").
 *  - A table that fails does not stop the others; the alert
 *    "retention.failed" tells the admins.
 *  - Only one run at a time (an advisory lock of the database).
 *  - What is on hold stays (Holds). The day, the class and the mode are read
 *    again right before a table is touched, so a hold placed or the deleting
 *    switched off in the middle of a run counts from the next table on.
 *
 * Added by hand (batch 49).
 */
final class RetentionJob
{
    /** The job of the night. */
    public static function run(): ?RetentionRun
    {
        return self::go(false, null);
    }

    /** "Count now" on the page: never deletes. */
    public static function count(string $userId): ?RetentionRun
    {
        return self::go(true, $userId);
    }

    /** Null: another run is on its way. */
    private static function go(bool $countOnly, ?string $userId): ?RetentionRun
    {
        if (! DB::selectOne("select pg_try_advisory_lock(hashtext('retention.run')) as ok")->ok) {
            return null;
        }

        try {
            // One that was cut off (a restart of the server) will not come to its end any more.
            RetentionRun::query()->where('state', RetentionRun::RUNNING)->update(['state' => RetentionRun::FAILED, 'finished_at' => now()]);
            $run = new RetentionRun;
            $run->forceFill(['mode' => ! $countOnly && RetentionMode::isReal() ? RetentionMode::REAL : RetentionMode::REHEARSAL, 'state' => RetentionRun::RUNNING, 'asked_by' => $userId, 'started_at' => now()])->save();
            self::work($run);
            $countOnly || self::tell($run);

            return $run;
        } finally {
            DB::select("select pg_advisory_unlock(hashtext('retention.run'))");
        }
    }

    private static function work(RetentionRun $run): void
    {
        $end = microtime(true) + 60 * (int) RetentionSettings::get('limit_minutes');
        $sum = ['due' => 0, 'removed' => 0, 'errors' => 0];
        $partial = false;

        foreach (Keepers::plan() as ['class' => $class, 'lines' => $lines]) {
            foreach ($lines as $keeper) {
                if (microtime(true) > $end) {
                    $partial = true;

                    break 2;
                }

                $line = new RetentionRunLine;
                $line->forceFill(['retention_run_id' => $run->getKey(), 'class_key' => $class->key, 'table_name' => $keeper->table, 'kind' => $keeper->kind, 'removed' => 0]);

                try {
                    self::look($keeper, $line);

                    if ($run->mode === RetentionMode::REAL && $keeper->kind === 'night' && $line->due > 0) {
                        $partial = ! self::remove($keeper, $line, $end) || $partial;
                    }
                } catch (Throwable $e) {
                    $sum['errors']++;
                    // The kind of fault, never the text of the database: it may hold a value of a row.
                    $line->error = mb_substr(class_basename($e).($e instanceof QueryException ? ' '.$e->getCode() : ''), 0, 120);
                    Log::warning('retention: a table failed', ['table' => $keeper->table, 'error' => $line->error]);
                }

                $line->save();
                $sum['due'] += $keeper->kind === 'night' ? (int) $line->due : 0;
                $sum['removed'] += (int) $line->removed;
            }
        }

        $run->forceFill($sum + ['state' => $sum['errors'] > 0 ? RetentionRun::FAILED : ($partial ? RetentionRun::PARTIAL : RetentionRun::DONE), 'finished_at' => now()])->save();
    }

    /** Counts one table; writes nothing in it. */
    private static function look(Keeper $keeper, RetentionRunLine $line): void
    {
        if ($keeper->day === null) {
            return;
        }

        $cut = self::cutNow($keeper);
        $line->cutoff = $cut?->utc();

        DB::transaction(function () use ($keeper, $line, $cut) {
            self::limits();
            $line->oldest = $keeper->rows()->selectRaw('min('.$keeper->day.')::timestamp::date as day')->value('day');

            if ($cut !== null) {
                $line->due = $keeper->due($cut)->count();
                $line->held = Holds::any() ? $keeper->heldOf($cut)->count() : 0;
                $line->soon = $keeper->soon($cut, (int) RetentionSettings::get('soon_days'))->count();
            }
        });
    }

    /** False: the time was up before all was gone. */
    private static function remove(Keeper $keeper, RetentionRunLine $line, float $end): bool
    {
        // Read again: a hold, a longer period or the switch may have come since the run began.
        $cut = RetentionMode::isReal() ? self::cutNow($keeper) : null;

        if ($cut === null) {
            return true;
        }

        if ($keeper->way !== null) {
            $line->removed = ($keeper->way)($cut);

            return true;
        }

        $size = max(1, (int) RetentionSettings::get('batch'));

        do {
            $n = DB::transaction(function () use ($keeper, $cut, $size) {
                self::limits();
                $ids = $keeper->due($cut)->orderBy('id')->limit($size)->lock('for update skip locked')->pluck('id')->map(strval(...))->all();

                if ($ids === []) {
                    return 0;
                }

                $files = $keeper->files === null ? null : ($keeper->files)($ids);
                $gone = DB::table($keeper->table)->whereIn('id', $ids)->delete();
                $files === null || DB::afterCommit($files);

                return $gone;
            });
            $line->removed += $n;

            if ($n === $size) {
                usleep(1000 * (int) RetentionSettings::get('pause_ms'));
            }
        } while ($n === $size && microtime(true) < $end && RetentionMode::isReal());

        return $n < $size;
    }

    /** The day of a table as the class stands this minute. */
    private static function cutNow(Keeper $keeper): ?CarbonImmutable
    {
        $class = DataClass::query()->where('key', $keeper->class)->first();

        // A class or a name an admin took off the list: when in doubt, nothing goes.
        if ($class === null || ! in_array($keeper->table, $class->tableList(), true)) {
            return null;
        }

        return $keeper->cut(Periods::of($keeper->class), $keeper->stays($class->end_action), now());
    }

    private static function limits(): void
    {
        DB::statement("select set_config('lock_timeout', ?, true), set_config('statement_timeout', ?, true)", [(int) RetentionSettings::get('lock_seconds').'s', (int) RetentionSettings::get('statement_seconds').'s']);
    }

    private static function tell(RetentionRun $run): void
    {
        if ($run->mode === RetentionMode::REAL) {
            Audit::record('core.security.retention.run', $run, summary: __('retention_plan.audit.run', ['n' => (string) $run->removed], 'bn'),
                meta: ['removed' => $run->removed, 'errors' => $run->errors, 'state' => $run->state, 'tables' => $run->lines()->where('removed', '>', 0)->pluck('removed', 'table_name')->all()], business: false, actorType: 'system');
            RetentionRun::query()->where('started_at', '<', now()->subMonthsNoOverflow((int) RetentionSettings::get('runs_months')))->delete();
        }

        try {
            $run->errors > 0
                ? AlertService::raise('retention.failed', 'nightly', 'warning', $run->errors, 0, 'count', ['tables' => $run->lines()->whereNotNull('error')->pluck('table_name')->implode(', ')])
                : AlertService::clear('retention.failed', 'nightly');
            $late = Holds::late();
            $late > 0 ? AlertService::raise('retention.holds', 'nightly', 'warning', $late, 0, 'count', []) : AlertService::clear('retention.holds', 'nightly');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
