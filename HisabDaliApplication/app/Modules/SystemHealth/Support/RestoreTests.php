<?php

namespace App\Modules\SystemHealth\Support;

use App\Models\User;
use App\Modules\SystemHealth\Models\RestoreTest;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M26.02 Restore tests and DR drills: recording, the result, sign-off and
 * the isolated environment's destruction. Added by hand.
 *
 * The result follows the status flow of M26.02 §6:
 *  - any check "fail" → failed (final);
 *  - the test was stopped halfway (cancelled) → failed with
 *    restore_completed "not_run" (edge case "Cancellation");
 *  - a DR drill or incident restore whose service-ready time is more than
 *    rto_minutes (4 hours) after the start → failed, even if the data came
 *    back (FR-M26.02-09, AC-M26.02-07);
 *  - no service-ready time yet → running;
 *  - every check "pass" → passed; a check left "not_run" → failed.
 * measured_times is worked out: pass when both times are recorded.
 * A failed test raises NTF-31 critical (backup.restore_failed, MSG-M26.02-03);
 * two tests in a row whose data step took longer than
 * backup.restore_slow_minutes raise MSG-M26.02-13 (warning).
 *
 * The automated monthly test is RestoreRun (batch 49): this server brings
 * its own backup back into a throw-away database and records the result
 * through record() and complete() with $admin null (actor "system"), like
 * the manual form does with an admin.
 */
final class RestoreTests
{
    /** The checks of BR-M26.02-06, in order. */
    public const CHECKS = ['restore_completed', 'keys_available', 'ledger_balanced', 'party_balances', 'stock_balances', 'row_counts', 'audit_digest', 'files_sample', 'app_smoke', 'measured_times'];

    public const RESULTS = ['pass', 'fail', 'not_run'];

    /**
     * Record a new test (or the monthly job's result).
     *
     * @param  array{kind: string, environment: string, backup_label: string, restore_point: CarbonImmutable, started_at: CarbonImmutable, data_ready_at?: ?CarbonImmutable, service_ready_at?: ?CarbonImmutable, checks: array, notes?: ?string, stopped?: bool, wal_age_at_point_s?: ?int, breach_incident_id?: ?string, system_alert_id?: ?string}  $data
     */
    public static function record(array $data, ?User $admin = null): RestoreTest
    {
        $test = DB::transaction(function () use ($data, $admin) {
            $test = new RestoreTest;
            $test->forceFill(self::values($data) + [
                'recorded_by' => $admin?->getKey(),
                'created_by' => $admin?->getKey(),
            ]);
            $test->forceFill(['status' => self::result($test, (bool) ($data['stopped'] ?? false))]);
            if ($test->status !== RestoreTest::RUNNING) {
                $test->finished_at = now();
            }
            $test->save();

            self::audit($test, $admin, $admin ? 'admin.restore_test.recorded' : 'core.security.restore_test.started');
            if ($admin === null && $test->status !== RestoreTest::RUNNING) {
                self::audit($test, null, 'core.security.restore_test.finished');
            }

            return $test;
        });

        self::afterResult($test);

        return $test;
    }

    /** Finish a running test with its times and checks (the form's edit, or the monthly job's second call). */
    public static function complete(RestoreTest $test, array $data, ?User $admin = null): RestoreTest
    {
        if ($test->status !== RestoreTest::RUNNING) {
            throw new RestoreTestException('final');
        }

        DB::transaction(function () use ($test, $data, $admin) {
            $test->forceFill(self::values($data + [
                'kind' => $test->kind, 'environment' => $test->environment, 'backup_label' => $test->backup_label,
                'restore_point' => $test->restore_point, 'started_at' => $test->started_at,
            ]));
            $test->forceFill(['status' => self::result($test, (bool) ($data['stopped'] ?? false))]);
            if ($test->status !== RestoreTest::RUNNING) {
                $test->finished_at = now();
            }
            $test->save();

            self::audit($test, $admin, $admin ? 'admin.restore_test.recorded' : 'core.security.restore_test.finished');
        });

        self::afterResult($test);

        return $test;
    }

    /** Super admin sign-off with step-up (FR-M26.02-09, MSG-M26.02-07). */
    public static function signOff(RestoreTest $test, User $admin, ?string $code, ?string $note = null): RestoreTest
    {
        if (! $test->needsSignOff()) {
            throw new RestoreTestException($test->status === RestoreTest::PASSED ? 'already_signed' : 'cannot_sign');
        }

        if (! StepUp::verify($admin, $code)) {
            throw new RestoreTestException('step_up');
        }

        DB::transaction(function () use ($test, $admin, $note) {
            $test->forceFill(['signed_off_by' => $admin->getKey(), 'signed_off_at' => now()])->save();
            Audit::record('admin.restore_test.signed_off', $test,
                summary: __('system_health.audit.signed_off', ['label' => $test->backup_label], 'bn'),
                meta: array_filter(['kind' => $test->kind, 'note' => $note]),
                business: false);
        });

        return $test;
    }

    /** The isolated environment was destroyed (FR-M26.02-10). */
    public static function markDestroyed(RestoreTest $test, ?User $admin, ?CarbonImmutable $at = null): RestoreTest
    {
        if (! $test->needsDestroy()) {
            throw new RestoreTestException('cannot_destroy');
        }

        DB::transaction(function () use ($test, $admin, $at) {
            $test->forceFill(['destroyed_at' => $at ?? now()])->save();
            Audit::record('core.security.restore_env.destroyed', $test,
                summary: __('system_health.audit.destroyed', ['label' => $test->backup_label], 'bn'),
                meta: ['kind' => $test->kind],
                business: false, actorType: $admin ? null : 'system');
        });

        return $test;
    }

    /** Checks as stored: {key: {result, note?}}; measured_times worked out from the times. */
    public static function normaliseChecks(array $checks, ?\DateTimeInterface $dataReady, ?\DateTimeInterface $serviceReady): array
    {
        $out = [];
        foreach (self::CHECKS as $key) {
            $given = (array) ($checks[$key] ?? []);
            $result = in_array($given['result'] ?? null, self::RESULTS, true) ? $given['result'] : 'not_run';
            $note = trim((string) ($given['note'] ?? ''));

            if ($key === 'measured_times') {
                $result = $dataReady !== null && $serviceReady !== null ? 'pass' : 'not_run';
                $note = $result === 'pass' ? '' : ($note !== '' ? $note : __('system_health.restore.times_missing', [], 'bn'));
            }

            $out[$key] = array_filter(['result' => $result, 'note' => $note === '' ? null : mb_substr($note, 0, (int) HealthSettings::get('check_note_max'))], fn ($v) => $v !== null);
        }

        return $out;
    }

    /** The result the rules give for a test's current values. */
    public static function result(RestoreTest $test, bool $stopped = false): string
    {
        $checks = (array) $test->checks;
        $results = array_map(fn ($c) => (string) ($c['result'] ?? 'not_run'), $checks);

        if (in_array('fail', $results, true) || $stopped) {
            return RestoreTest::FAILED;
        }

        $rto = $test->rtoSeconds();
        if ($rto !== null && in_array($test->kind, RestoreTest::SIGNED_KINDS, true) && $rto > (int) HealthSettings::get('rto_minutes') * 60) {
            return RestoreTest::FAILED;
        }

        if ($test->service_ready_at === null) {
            return RestoreTest::RUNNING;
        }

        return in_array('not_run', $results, true) ? RestoreTest::FAILED : RestoreTest::PASSED;
    }

    /** The first check that kept the test from passing, for MSG-M26.02-03. */
    public static function firstProblem(RestoreTest $test): string
    {
        foreach ((array) $test->checks as $key => $check) {
            if (($check['result'] ?? null) === 'fail') {
                return (string) $key;
            }
        }

        $rto = $test->rtoSeconds();
        if ($rto !== null && $rto > (int) HealthSettings::get('rto_minutes') * 60) {
            return 'rto';
        }

        foreach ((array) $test->checks as $key => $check) {
            if (($check['result'] ?? null) === 'not_run') {
                return (string) $key;
            }
        }

        return 'restore_completed';
    }

    /** The latest passed test of these kinds, or null. */
    public static function lastPassed(array $kinds): ?RestoreTest
    {
        return RestoreTest::query()->whereIn('kind', $kinds)->where('status', RestoreTest::PASSED)->latest('finished_at')->first();
    }

    private static function values(array $data): array
    {
        $dataReady = $data['data_ready_at'] ?? null;
        $serviceReady = $data['service_ready_at'] ?? null;

        $checks = self::normaliseChecks((array) ($data['checks'] ?? []), $dataReady, $serviceReady);
        if (! empty($data['stopped'])) {
            $checks['restore_completed'] = ['result' => 'not_run', 'note' => trim((string) ($data['checks']['restore_completed']['note'] ?? '')) ?: __('system_health.restore.cancelled_note', [], 'bn')];
        }

        return array_filter([
            'kind' => $data['kind'],
            'environment' => $data['environment'],
            'backup_label' => BackupRuns::safeLabel((string) $data['backup_label']) ?? '-',
            'restore_point' => $data['restore_point'],
            'started_at' => $data['started_at'],
            'data_ready_at' => $dataReady,
            'service_ready_at' => $serviceReady,
            'wal_age_at_point_s' => $data['wal_age_at_point_s'] ?? null,
            'checks' => $checks,
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? mb_substr((string) $data['notes'], 0, (int) HealthSettings::get('notes_max')) : null,
            'breach_incident_id' => $data['breach_incident_id'] ?? null,
            'system_alert_id' => $data['system_alert_id'] ?? null,
        ], fn ($v) => $v !== null) + ['data_ready_at' => null, 'service_ready_at' => null, 'notes' => null];
    }

    private static function audit(RestoreTest $test, ?User $admin, string $event): void
    {
        Audit::record($event, $test,
            summary: __('system_health.audit.recorded', [
                'kind' => __('restore_tests.options.kind.'.$test->kind, [], 'bn'),
                'status' => __('restore_tests.options.status.'.$test->status, [], 'bn'),
            ], 'bn'),
            meta: ['kind' => $test->kind, 'environment' => $test->environment, 'status' => $test->status, 'rto_s' => $test->rtoSeconds()],
            business: false, actorType: $admin ? null : 'system');
    }

    /** Alerts after a result: a failure is critical, a pass clears the failure alert, a slow restore warns. */
    private static function afterResult(RestoreTest $test): void
    {
        if ($test->status === RestoreTest::FAILED) {
            AlertService::raise('backup.restore_failed', 'restore_tests', 'critical', 1, 0, 'count', [
                'check' => self::firstProblem($test),
                'kind' => $test->kind,
                'test_id' => (string) $test->getKey(),
            ]);
        } elseif ($test->status === RestoreTest::PASSED) {
            AlertService::clear('backup.restore_failed', 'restore_tests');
        }

        if ($test->status === RestoreTest::RUNNING || $test->kind === 'file_restore') {
            return;
        }

        $limit = (int) MonitorSettings::get('backup_restore_slow_minutes') * 60;
        $lastTwo = RestoreTest::query()->where('kind', '<>', 'file_restore')->where('status', '<>', RestoreTest::RUNNING)
            ->whereNotNull('data_ready_at')->latest('started_at')->limit(2)->get();

        if ($lastTwo->count() === 2 && $lastTwo->every(fn (RestoreTest $t) => (int) $t->dataSeconds() > $limit)) {
            AlertService::raise('backup.restore_slow', 'restore_tests', 'warning', (int) $test->dataSeconds(), $limit, 's', [
                'duration' => RestoreTest::duration($test->dataSeconds()),
            ]);
        } elseif ($test->dataSeconds() !== null && $test->dataSeconds() <= $limit) {
            AlertService::clear('backup.restore_slow', 'restore_tests');
        }
    }
}
