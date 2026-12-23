<?php

namespace App\Modules\PressJobs\Support;

use App\Models\Business;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressRates\Support\PressSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M46.01 What the press has in hand, by when it has to go out: late, today, tomorrow, later, ready. Reads only. Added by hand (batch 28). */
final class JobBoard
{
    /** More than this at once is no board any more: the rest is found by the search. */
    public const MOST = 300;

    /** @return array<string, Collection<int, PressJob>> every part, also an empty one */
    public static function of(Business $business): array
    {
        $today = PressSettings::today();
        $tomorrow = CarbonImmutable::parse($today)->addDay()->toDateString();
        $rows = Jobs::query($business)->whereIn('state', [PressJob::PLANNED, PressJob::ACTIVE, PressJob::READY])->orderBy('due_on')->orderByDesc('urgent')->orderByRaw('due_time nulls last')->orderBy('serial')->limit(self::MOST)->get();
        $parts = $rows->groupBy(fn (PressJob $job) => match (true) {
            $job->state === PressJob::READY => 'ready',
            $job->isLate() => 'late',
            $job->due_on->toDateString() === $today => 'today',
            $job->due_on->toDateString() === $tomorrow => 'tomorrow',
            default => 'later',
        });

        return collect(['late', 'today', 'tomorrow', 'later', 'ready'])->mapWithKeys(fn (string $k) => [$k => $parts->get($k, collect())])->all();
    }
}
