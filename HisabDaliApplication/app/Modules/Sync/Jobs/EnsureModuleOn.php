<?php

namespace App\Modules\Sync\Jobs;

use App\Modules\Sync\Support\JobGuard;
use Closure;

/**
 * Queue job middleware for jobs that cannot extend BusinessJob
 * (FR-M31.04-04): skips the job when its business is closed or suspended
 * or the module is off. The job needs a public businessId or business_id
 * property (or businessId() method). Added by hand.
 *
 *     public function middleware(): array
 *     {
 *         return [new EnsureModuleOn('agri.labor')];
 *     }
 */
final class EnsureModuleOn
{
    public function __construct(private readonly string $moduleKey, private readonly bool $runWhenLimited = true) {}

    public function handle(object $job, Closure $next): mixed
    {
        $businessId = match (true) {
            method_exists($job, 'businessId') => $job->businessId(),
            isset($job->businessId) => $job->businessId,
            isset($job->business_id) => $job->business_id,
            default => null,
        };

        $reason = JobGuard::skipReason($businessId ? (string) $businessId : null, $this->moduleKey, $this->runWhenLimited);

        if ($reason !== null) {
            JobGuard::logSkipped($job::class, $businessId ? (string) $businessId : null, $this->moduleKey, $reason);

            if (method_exists($job, 'delete') && property_exists($job, 'job') && $job->job !== null) {
                $job->delete();
            }

            return null;
        }

        return $next($job);
    }
}
