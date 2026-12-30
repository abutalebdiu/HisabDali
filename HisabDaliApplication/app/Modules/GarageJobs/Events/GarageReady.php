<?php

namespace App\Modules\GarageJobs\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** M84.02 A job was marked ready, after the transaction. Nobody is told by this alone: an SMS waits some minutes, so that one press back stops it (App\Modules\GarageReminders). Added by hand (batch 47). */
final class GarageReady
{
    use Dispatchable;

    public function __construct(public readonly string $jobId, public readonly string $businessId) {}
}
