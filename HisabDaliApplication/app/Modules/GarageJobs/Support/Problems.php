<?php

namespace App\Modules\GarageJobs\Support;

use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobProblem as P;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M84.02 The problems of a job card after it was opened: one more, what the mechanic found, done or not done. Added by hand (batch 47). */
final class Problems
{
    /** @throws GarageJobException state, problem, many_problems */
    public static function add(GarageJob $job, ?string $words): P
    {
        return DB::transaction(function () use ($job, $words) {
            $row = Jobs::lock($job);
            Jobs::assertOpen($row);
            $words = Jobs::text($words, 300) ?? throw new GarageJobException('problem', [], 'words');

            if ($row->problems()->count() >= ($most = (int) Settings::get('problems_max'))) {
                throw new GarageJobException('many_problems', ['n' => Display::number($most)], 'words');
            }

            $problem = new P;
            $problem->forceFill(['job_id' => $row->getKey(), 'business_id' => $row->business_id, 'position' => 1 + (int) $row->problems()->reorder()->max('position'), 'words' => $words, 'state' => P::OPEN])->save();

            return $problem;
        });
    }

    /** Only keys that are given change. @param array<string, mixed> $data found, state, reason @throws GarageJobException state, not_done_reason */
    public static function write(P $problem, array $data): P
    {
        return DB::transaction(function () use ($problem, $data) {
            $job = Jobs::lock($problem->job);
            Jobs::assertOpen($job);
            $row = P::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($problem->getKey());
            array_key_exists('found', $data) && $row->found = Jobs::text($data['found'], 500);

            if (in_array($data['state'] ?? null, P::STATES, true)) {
                $row->state = (string) $data['state'];
                $row->reason = $row->state === P::NOT_DONE ? Jobs::text($data['reason'] ?? null, 200) ?? throw new GarageJobException('not_done_reason', [], 'reason') : null;
            }

            $row->save();

            return $problem->setRawAttributes($row->getAttributes(), true);
        });
    }
}
