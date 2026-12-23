<?php

namespace App\Modules\PressSteps\Support;

use App\Models\Business;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\JobBoard;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressSteps\Models\PressJobStep;
use App\Modules\PressSteps\Models\PressStep;
use Illuminate\Support\Collection;

/**
 * M46.03 The board of the workshop: jobs by the step they are in, late and
 * urgent ones first. Reads only, and never a price. Added by hand (batch 29).
 */
final class StepBoard
{
    /** Not begun yet; being worked on without steps. */
    public const WAITING = 'waiting';

    public const NONE = 'none';

    /**
     * @return array<string, array{name: ?string, jobs: Collection<int, PressJob>}> by the step of the list, or 'own:' and the name of a step that only a job has;
     *                                                                              steps of the list are there also when nothing is in them
     */
    public static function of(Business $business): array
    {
        $jobs = Jobs::query($business)->whereIn('state', PressJob::TO_DO)->with('steps')->orderBy('due_on')->orderByRaw('due_time nulls last')->orderBy('serial')->limit(JobBoard::MOST)->get()
            ->sortBy(fn (PressJob $j) => [$j->isLate() ? 0 : 1, $j->urgent ? 0 : 1], SORT_REGULAR)->values();
        $out = [self::WAITING => ['name' => null, 'jobs' => collect()]];

        foreach (Steps::of($business) as $step) {
            /** @var PressStep $step */
            $out[(string) $step->getKey()] = ['name' => $step->name, 'jobs' => collect()];
        }

        foreach ($jobs as $job) {
            $step = JobSteps::current($job->steps);
            $key = match (true) {
                $job->state === PressJob::PLANNED => self::WAITING,
                $step === null => self::NONE,
                default => self::key($step),
            };
            $out[$key] ??= ['name' => $step?->name, 'jobs' => collect()];
            $out[$key]['jobs']->push($job);
        }

        return $out;
    }

    /** A step that is out of the list still has its own place, by its name. */
    private static function key(PressJobStep $step): string
    {
        return $step->step_id !== null ? (string) $step->step_id : 'own:'.$step->name;
    }
}
