<?php

namespace App\Modules\ConBills\Support;

use App\Models\Business;
use App\Modules\ConProjects\Models\ConProject;
use Illuminate\Database\Eloquent\Builder;

/** M45.05 Retention that clients still hold, by project, with the day it is due (the end of the time for defects). Added by hand (batch 28). */
final class SecurityList
{
    /**
     * @param  Builder<ConProject>  $projects
     * @return list<array{project: ConProject, held: int, due_on: ?string, late: bool}> the longest due first, then those without a day
     */
    public static function retentions(Business $business, Builder $projects): array
    {
        $rows = $projects->with(['party', 'operation'])->get();
        $books = ConBooks::balances((string) $business->getKey(), $rows->map(fn (ConProject $p) => (string) $p->operation_id)->all());
        $today = BillSettings::today();
        $out = [];

        foreach ($rows as $project) {
            $held = $books[(string) $project->operation_id][ConBooks::RETENTION] ?? 0;
            $due = $project->defects_until?->toDateString();
            $held > 0 && $out[] = ['project' => $project, 'held' => $held, 'due_on' => $due, 'late' => $due !== null && $due < $today];
        }

        usort($out, fn (array $a, array $b) => [$a['due_on'] ?? '9999', $a['project']->name] <=> [$b['due_on'] ?? '9999', $b['project']->name]);

        return $out;
    }
}
