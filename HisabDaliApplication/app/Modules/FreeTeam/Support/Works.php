<?php

namespace App\Modules\FreeTeam\Support;

use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\Projects;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Models\FreeTeamWork;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M47.04 The only writer of free_team_works: a piece of work agreed for a
 * sum, or percent of the money a project brings in. Agreeing owes nobody
 * anything; that comes with Support\Earnings. Added by hand (batch 29).
 */
final class Works
{
    /**
     * @param  array{basis: string, what: string, total?: ?int, percent_bp?: ?int, day: string, due?: ?string, note?: ?string, key: string}  $data  total in paisa
     *
     * @throws \App\Modules\FreeProjects\Support\FreeException
     */
    public static function agree(FreeProject $project, FreeTeamPerson $person, array $data, string $userId): FreeTeamWork
    {
        return DB::transaction(function () use ($project, $person, $data, $userId) {
            $project = self::open($project);
            $person = People::lock($person);
            (string) $person->business_id === (string) $project->business_id && ! $person->isArchived() || throw Refuse::because('person', [], 'person_id');
            $old = FreeTeamWork::query()->withoutGlobalScope('business')->where('business_id', $project->business_id)->where('form_key', $data['key'])->first();

            if ($old !== null) {
                return $old;
            }

            $percent = $data['basis'] === FreeTeamEarning::PERCENT;
            $percent || ($data['total'] ?? 0) > 0 || throw Refuse::because('sum_missing', [], 'total');
            ! $percent || ($data['percent_bp'] ?? 0) > 0 || throw Refuse::because('percent_missing', [], 'percent');

            $work = new FreeTeamWork;
            $work->forceFill(['business_id' => $project->business_id, 'project_id' => $project->getKey(), 'person_id' => $person->getKey(), 'basis' => $data['basis'], 'what' => $data['what'],
                'total_paisa' => $percent ? null : $data['total'], 'percent_bp' => $percent ? $data['percent_bp'] : null, 'agreed_on' => $data['day'], 'due_on' => $data['due'] ?? null, 'note' => $data['note'] ?? null, 'form_key' => $data['key'], 'created_by' => $userId])->save();
            Audit::record('service.freelance.team.work_agreed', $work, summary: __('free_team.audit.work', ['name' => $person->name(), 'what' => $work->what], 'bn'), business: (string) $work->business_id);

            return $work;
        });
    }

    /** Done, open again, or cancelled (only while nothing of it stands). @throws \App\Modules\FreeProjects\Support\FreeException work_step, work_earned */
    public static function move(FreeTeamWork $work, string $to, ?string $reason = null): FreeTeamWork
    {
        return DB::transaction(function () use ($work, $to, $reason) {
            $work = self::lock($work);
            in_array([$work->state, $to], [[FreeTeamWork::OPEN, FreeTeamWork::DONE], [FreeTeamWork::DONE, FreeTeamWork::OPEN], [FreeTeamWork::OPEN, FreeTeamWork::CANCELLED]], true) || throw Refuse::because('work_step');
            $to === FreeTeamWork::CANCELLED && $work->earnings()->standing()->exists() && throw Refuse::because('work_earned');
            $work->forceFill(['state' => $to, 'state_reason' => $reason])->save();
            Audit::record('service.freelance.team.work_state', $work, summary: __('free_team.audit.work_state', ['what' => $work->what, 'state' => __('free_team.work_states.'.$to, [], 'bn')], 'bn'), meta: array_filter(['reason' => $reason]), business: (string) $work->business_id);

            return $work;
        });
    }

    /** Inside a transaction, after the project and the person. */
    public static function lock(FreeTeamWork $work): FreeTeamWork
    {
        return FreeTeamWork::query()->withoutGlobalScope('business')->whereKey($work->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Written so far of these. @param iterable<FreeTeamWork> $works @return array<string, int> work => paisa */
    public static function done(iterable $works): array
    {
        $ids = collect($works)->map(fn (FreeTeamWork $w) => (string) $w->getKey())->all();
        $sums = $ids === [] ? [] : FreeTeamEarning::query()->withoutGlobalScope('business')->whereIn('work_id', $ids)->standing()->groupBy('work_id')->selectRaw('work_id, sum(amount_paisa) as n')->pluck('n', 'work_id')->all();

        return collect($ids)->mapWithKeys(fn (string $id) => [$id => (int) ($sums[$id] ?? 0)])->all();
    }

    /** The project held, and still taking entries. @throws \App\Modules\FreeProjects\Support\FreeException */
    public static function open(FreeProject $project): FreeProject
    {
        $project = Projects::lock($project);
        $project->isOpen() || throw Refuse::because('project_closed', ['name' => $project->name], 'project_id');

        return $project;
    }
}
