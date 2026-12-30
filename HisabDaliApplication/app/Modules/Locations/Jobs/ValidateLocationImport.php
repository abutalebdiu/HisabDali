<?php

namespace App\Modules\Locations\Jobs;

use App\Modules\Locations\Support\Import\PlaceImports;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * M03.05 The queued job of the import that compares a file with the places (queue
 * "imports", one try: PlaceImports takes a job that got lost up again).
 * Added by hand (batch 50).
 */
class ValidateLocationImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public string $importId, public string $language)
    {
        $this->timeout = PlaceImports::rule('job_minutes') * 60;
        $this->onQueue((string) config('hisabdali.locations.import.queue'));
    }

    public function handle(): void
    {
        $before = app()->getLocale();
        app()->setLocale($this->language);

        try {
            PlaceImports::compare($this->importId);
        } finally {
            app()->setLocale($before);
        }
    }
}
