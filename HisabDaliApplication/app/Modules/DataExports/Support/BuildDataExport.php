<?php

namespace App\Modules\DataExports\Support;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * M26.07 The queued job export.build (queue "exports"). Added by hand.
 * One try per dispatch: a crashed worker leaves the row "running", the
 * hourly purge fails it after export.job_time_limit_minutes, and a queued
 * row the worker never took is dispatched again after
 * export.requeue_after_minutes. The work is in ExportBuilder::run().
 */
class BuildDataExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public string $exportId)
    {
        $this->timeout = (int) ExportSettings::get('job_time_limit_minutes') * 60;
        $this->onQueue((string) ExportSettings::get('queue'));
    }

    public function handle(): void
    {
        ExportBuilder::run($this->exportId);
    }
}
