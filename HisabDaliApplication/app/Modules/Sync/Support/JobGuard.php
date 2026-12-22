<?php

namespace App\Modules\Sync\Support;

use App\Models\Business;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SystemHealth\Support\JobRunLog;
use Illuminate\Support\Facades\Log;

/**
 * M31.04 background jobs (FR-M31.04-04, -08, AC-M31.04-03): a job that
 * works for one business re-checks, when it starts, that the business is
 * still there and open and that the job's module is still on. If not, the
 * job ends as "skipped": no retry, no failure alert, one job_runs row with
 * the reason. Added by hand.
 *
 * For a queued job, extend App\Modules\Sync\Jobs\BusinessJob (or add the
 * job middleware App\Modules\Sync\Jobs\EnsureModuleOn). For a nightly loop
 * over businesses, ask per business:
 *
 *     foreach ($schedules as $s) {
 *         if (JobGuard::skip($s->business_id, 'agri.labor', 'labour.wage_reminders')) {
 *             continue;
 *         }
 *         …
 *     }
 *
 * Reasons: business_missing, business_closed, business_suspended,
 * business_limited (only when the job does not run for limited businesses),
 * module_off.
 */
final class JobGuard
{
    public const SKIPPED = 'skipped';

    /** Why the job must not run for this business now; null = run. */
    public static function skipReason(Business|string|null $business, ?string $moduleKey, bool $runWhenLimited = true): ?string
    {
        $b = $business instanceof Business ? $business : ($business ? Business::query()->find($business) : null);

        if ($b === null) {
            return 'business_missing';
        }

        if ($b->status === 'closed') {
            return 'business_closed';
        }

        if ($b->status === 'suspended') {
            return 'business_suspended';
        }

        if (! $runWhenLimited && SyncGate::limited($b)) {
            return 'business_limited';
        }

        // A queue worker lives longer than one request: read the switches as they are now.
        ModuleSwitch::flush();
        ModuleCatalog::flush();

        if (! SyncGate::moduleOn($b, $moduleKey)) {
            return 'module_off';
        }

        return null;
    }

    /** skipReason() that also writes the "skipped" row; true = do not run. */
    public static function skip(Business|string|null $business, ?string $moduleKey, string $job, bool $runWhenLimited = true): bool
    {
        $reason = self::skipReason($business, $moduleKey, $runWhenLimited);

        if ($reason === null) {
            return false;
        }

        self::logSkipped($job, $business instanceof Business ? (string) $business->getKey() : ($business ? (string) $business : null), $moduleKey, $reason);

        return true;
    }

    public static function logSkipped(string $job, ?string $businessId, ?string $moduleKey, string $reason): void
    {
        // An anonymous class name holds a NUL byte, which a text column refuses.
        $job = str_contains($job, '@anonymous') ? strstr($job, '@anonymous', true).'@anonymous' : $job;
        $job = str_replace("\0", '', $job);

        try {
            JobRunLog::write(mb_substr($job, 0, 60), self::SKIPPED, [
                'business_id' => $businessId,
                'module' => $moduleKey,
                'reason' => $reason,
            ]);
        } catch (\Throwable $e) {
            Log::info('Business job skipped', ['job' => $job, 'business_id' => $businessId, 'module' => $moduleKey, 'reason' => $reason]);
        }
    }
}
