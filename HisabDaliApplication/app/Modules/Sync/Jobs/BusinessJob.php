<?php

namespace App\Modules\Sync\Jobs;

use App\Models\Business;
use App\Modules\Sync\Support\JobGuard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * M31.04 contract (SRS R1 Part 2b §10): every queued job that works for
 * one business extends this class and declares its module. handle()
 * re-checks the business and the module when the job starts; if either is
 * off it ends as "skipped" (no retry, no failure alert) and logs why
 * (FR-M31.04-04, AC-M31.04-03). Added by hand.
 *
 *     final class SendWageReminders extends BusinessJob
 *     {
 *         public function __construct(public string $businessId) {}
 *         public function moduleKey(): string { return 'agri.labor'; }
 *         public function businessId(): string { return $this->businessId; }
 *         protected function run(Business $business): void { … }
 *     }
 *     SendWageReminders::dispatch($business->id);
 */
abstract class BusinessJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Module this job belongs to: checked when it starts. */
    abstract public function moduleKey(): string;

    /** Business the job works for. */
    abstract public function businessId(): string;

    abstract protected function run(Business $business): void;

    /** Run for a business whose free plan limit is reached (reads, reminders: yes; sending SMS for it: the job says no). */
    protected function runWhenLimited(): bool
    {
        return true;
    }

    /** Name in job_runs. */
    public function jobName(): string
    {
        return static::class;
    }

    public function handle(): void
    {
        $business = Business::query()->find($this->businessId());
        $reason = JobGuard::skipReason($business, $this->moduleKey(), $this->runWhenLimited());

        if ($reason !== null) {
            JobGuard::logSkipped($this->jobName(), $this->businessId(), $this->moduleKey(), $reason);
            // Skipped is final: take the job off the queue without a retry or a failed-job row.
            if ($this->job !== null) {
                $this->delete();
            }

            return;
        }

        $this->run($business);
    }
}
