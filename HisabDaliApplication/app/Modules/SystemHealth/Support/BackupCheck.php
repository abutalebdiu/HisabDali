<?php

namespace App\Modules\SystemHealth\Support;

use App\Modules\SystemHealth\Models\RestoreTest;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\Cache;

/**
 * M26.02 The "backup.check" job, every 5 minutes (FR-M26.02-06, -08).
 * Added by hand; registered in routes/console.php ("backup-check").
 *
 * It reads backup_runs: the rows of this server's own nightly backup
 * (Backups, batch 49) and those a hosting reports:
 *  - backup.wal_age: age of the last good WAL archive row; warning at
 *    backup.wal_warn_minutes, critical at backup.wal_critical_minutes
 *    (MSG-M26.02-01). Not measured while no WAL row was ever recorded.
 *  - backup.base_age: no good base backup, or the last one older than
 *    backup.base_max_age_hours → critical (MSG-M26.02-02), also on a new
 *    environment before its first backup (edge case "Empty data").
 *  - backup.restore_test_overdue / backup.drill_overdue: no passed restore
 *    test (monthly or drill) younger than 35 days, no passed DR drill
 *    younger than 100 days → warning (MSG-M26.02-05, -06).
 *  - backup.run_failed: the last run of the database or of the files failed →
 *    critical at once, not only after 26 hours;
 *  - backup.files_late, backup.copy_missing, while the server's own backup is
 *    on: no copy of the files within the same hours → critical; the newest
 *    copy is not in the second place that is set → warning.
 * Each breach raises or updates its alert; a clear check starts the alert's
 * auto-resolve timer. Its heartbeat is kept in the cache; job_runs gets a row
 * only when it fails or finds a problem (FR-M26.03-11), and a failure writes
 * the audit event core.security.backup.check_failed. A cache lock lets only
 * one copy run at a time (two scheduler instances, edge case "Duplicates").
 *
 * @return array{status: string, problems: list<string>}
 */
final class BackupCheck
{
    public const NAME = 'backup.check';

    public static function run(): array
    {
        $lock = Cache::lock('monitor:backup_check', 240);

        if (! $lock->get()) {
            return ['status' => 'skipped', 'problems' => []];
        }

        try {
            Heartbeat::beat('backup_check');
            $problems = self::evaluate();

            if ($problems !== []) {
                JobRunLog::write(self::NAME, 'done', ['problems' => $problems]);
            }

            return ['status' => 'done', 'problems' => $problems];
        } catch (\Throwable $e) {
            JobRunLog::write(self::NAME, 'failed', [], $e->getMessage());
            Audit::record('core.security.backup.check_failed', null,
                summary: __('system_health.audit.check_failed', [], 'bn'),
                meta: ['error_class' => $e::class],
                business: false, actorType: 'system');
            HealthLog::channel((string) HealthSettings::get('log_channel'))->error('backup.check failed', ['kind' => 'job', 'job' => self::NAME, 'error_class' => $e::class]);

            return ['status' => 'failed', 'problems' => []];
        } finally {
            $lock->release();
        }
    }

    /** @return list<string> the rules that are breached now */
    public static function evaluate(): array
    {
        $status = BackupRuns::status();
        $problems = [];

        // WAL archive age.
        if ($status['wal_age_s'] !== null) {
            [$severity, $limit] = AlertRules::judge('backup.wal_age', (float) $status['wal_age_s']);
            if ($severity !== null) {
                AlertService::raise('backup.wal_age', 'platform', $severity, $status['wal_age_s'], $limit, 's');
                $problems[] = 'backup.wal_age';
            } else {
                AlertService::clear('backup.wal_age', 'platform');
            }
        }

        // Base backup age (none at all is critical).
        $baseLimit = AlertRules::thresholds('backup.base_age')['critical'];
        if ($status['base_age_s'] === null) {
            AlertService::raise('backup.base_age', 'platform', 'critical', (float) $baseLimit, (float) $baseLimit, 's', ['missing' => 1]);
            $problems[] = 'backup.base_age';
        } else {
            [$severity, $limit] = AlertRules::judge('backup.base_age', (float) $status['base_age_s']);
            if ($severity !== null) {
                AlertService::raise('backup.base_age', 'platform', $severity, $status['base_age_s'], $limit, 's');
                $problems[] = 'backup.base_age';
            } else {
                AlertService::clear('backup.base_age', 'platform');
            }
        }

        $problems = [...$problems, ...self::own((float) $baseLimit)];

        // Restore test and DR drill overdue.
        foreach ([
            'backup.restore_test_overdue' => ['monthly_auto', 'dr_drill', 'incident_restore'],
            'backup.drill_overdue' => ['dr_drill'],
        ] as $rule => $kinds) {
            $last = RestoreTests::lastPassed($kinds);
            $limit = (float) AlertRules::thresholds($rule)['warning'];
            $days = $last?->finished_at ? (float) floor($last->finished_at->diffInDays(now())) : null;

            if ($days === null || $days >= $limit) {
                AlertService::raise($rule, 'platform', 'warning', $days ?? $limit, $limit, 'days', $last === null ? ['never' => 1] : []);
                $problems[] = $rule;
            } else {
                AlertService::clear($rule, 'platform');
            }
        }

        // Isolated environments left standing more than 24 hours (FR-M26.02-10) are listed on the page.
        $leftStanding = RestoreTest::query()->where('environment', 'isolated')->whereNull('destroyed_at')
            ->where('status', '<>', RestoreTest::RUNNING)->where('finished_at', '<', now()->subDay())->exists();
        if ($leftStanding) {
            $problems[] = 'backup.restore_env_left';
        }

        return $problems;
    }

    /** This server's own backup (batch 49). @return list<string> */
    private static function own(float $limit): array
    {
        $problems = [];
        $say = function (string $rule, string $scope, bool $wrong, string $severity, float $value, float $most, string $unit, array $context = []) use (&$problems): void {
            if (! $wrong) {
                AlertService::clear($rule, $scope);

                return;
            }

            AlertService::raise($rule, $scope, $severity, $value, $most, $unit, $context);
            $problems[] = $rule;
        };

        foreach (['base', 'files'] as $kind) {
            $failed = Backups::lastFailed($kind);
            $say('backup.run_failed', $kind, $failed !== null, 'critical', 1, 0, 'count', ['code' => (string) $failed?->error_code, 'resource' => (string) $failed?->backup_label]);
        }

        $state = Backups::on() ? Backups::state() : null;
        $files = $state === null || ! $state['files_on'] || $state['own_command'] ? null : ($state['files']?->finished_at === null ? $limit : (float) max(0, now()->getTimestamp() - $state['files']->finished_at->getTimestamp()));
        $say('backup.files_late', 'platform', $files !== null && $files >= $limit, 'critical', $files ?? 0, $limit, 's');

        $copy = $state !== null && $state['far']['disk'] !== null && ($state['far']['problem'] !== null || ($state['base'] !== null && $state['base']->far_at === null && $state['base']->finished_at->lt(now()->subHour())));
        $say('backup.copy_missing', 'platform', $copy, 'warning', 1, 0, 'count', ['code' => (string) ($state['far']['problem'] ?? $state['base']?->far_error ?? '')]);

        return array_values(array_unique($problems));
    }
}
