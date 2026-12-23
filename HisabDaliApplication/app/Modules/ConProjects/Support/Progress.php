<?php

namespace App\Modules\ConProjects\Support;

use App\Modules\ConProjects\Models\ConProgress;
use App\Modules\ConProjects\Models\ConProject;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M45.01 How far the work of a project is: typed by a person, in percent, by
 * day (the only writer of con_progress). It says nothing about money and is
 * never worked out from it. Whoever may change projects writes it, and the
 * one who looks after the site. Added by hand (batch 28).
 */
final class Progress
{
    public static function mayWrite(ConProject $project): bool
    {
        return Access::allows('service.contractor.project.manage')
            || ($project->manager_membership_id !== null && Access::allows('service.contractor.project.view') && (string) CurrentBusiness::membership()?->getKey() === (string) $project->manager_membership_id);
    }

    /**
     * @param  array<string, mixed>  $data  on_day, percent (0 to 100), note, reason (when it is less than before), form_key
     *
     * @throws ProjectException over, day_late, day_early, less
     */
    public static function record(ConProject $project, array $data, string $userId): ConProgress
    {
        return DB::transaction(function () use ($project, $data, $userId) {
            $row = Projects::lock($project)->load('operation');

            if (filled($data['form_key'] ?? null) && ($old = ConProgress::query()->withoutGlobalScope('business')->where('project_id', $row->getKey())->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            if ($row->isOver()) {
                throw new ProjectException('over', ['state' => $row->stateLabel()]);
            }

            [$day, $percent] = [(string) $data['on_day'], (int) $data['percent']];

            if ($day > ProjectSettings::today()) {
                throw new ProjectException('day_late', [], 'on_day');
            }

            if ($day < $row->starts_on->toDateString()) {
                throw new ProjectException('day_early', ['date' => Display::date($row->starts_on)], 'on_day');
            }

            $before = $row->progress()->where('on_day', '<=', $day)->first();

            if ($before !== null && $percent < $before->percent && mb_strlen(trim((string) ($data['reason'] ?? ''))) < 3) {
                throw new ProjectException('less', ['percent' => Display::number($before->percent)], 'reason');
            }

            $entry = (new ConProgress)->forceFill(['business_id' => $row->business_id, 'project_id' => $row->getKey(), 'on_day' => $day, 'percent' => $percent, 'note' => self::text($data['note'] ?? null), 'reason' => self::text($data['reason'] ?? null), 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId]);
            $entry->save();
            Audit::record('service.contractor.project.progress', $row, summary: __('con_projects.audit.progress', ['name' => $row->auditLabel(), 'percent' => Display::number($percent)], 'bn'), changes: Audit::compare(['percent' => $before?->percent], ['percent' => $percent]), business: (string) $row->business_id);

            return $entry;
        });
    }

    /** An entry written by mistake goes. */
    public static function remove(ConProgress $entry): void
    {
        DB::transaction(function () use ($entry) {
            $row = Projects::lock($entry->project)->load('operation');

            if ($row->isOver()) {
                throw new ProjectException('over', ['state' => $row->stateLabel()]);
            }

            if (ConProgress::query()->withoutGlobalScope('business')->whereKey($entry->getKey())->delete() > 0) {
                Audit::record('service.contractor.project.progress_removed', $row, summary: __('con_projects.audit.progress_removed', ['name' => $row->auditLabel()], 'bn'), changes: ['percent' => [$entry->percent, null], 'on_day' => [$entry->on_day->toDateString(), null]], business: (string) $row->business_id);
            }
        });
    }

    /**
     * The last entry of each project, in one query.
     *
     * @param  list<string>  $projectIds
     * @return array<string, ConProgress>
     */
    public static function latest(array $projectIds): array
    {
        return $projectIds === [] ? [] : ConProgress::query()->withoutGlobalScope('business')->whereIn('project_id', $projectIds)
            ->selectRaw('DISTINCT ON (project_id) con_progress.*')->orderBy('project_id')->orderByDesc('on_day')->orderByDesc('created_at')->orderByDesc('id')
            ->get()->keyBy(fn (ConProgress $p) => (string) $p->project_id)->all();
    }

    /** Days of the plan that are gone, in percent; null without a planned end. */
    public static function daysPercent(ConProject $project, ?string $today = null): ?int
    {
        if ($project->ends_on === null) {
            return null;
        }

        $start = CarbonImmutable::parse($project->starts_on->toDateString());
        $all = (int) $start->diffInDays($project->ends_on->toDateString()) + 1;
        $gone = (int) $start->diffInDays($project->handed_over_on?->toDateString() ?? $today ?? ProjectSettings::today(), false) + 1;

        return max(0, min(100, intdiv(max(0, $gone) * 100, $all)));
    }

    /** One sum as percent of another, rounded down; null when there is nothing to compare with. */
    public static function share(int $part, ?int $whole): ?int
    {
        return $whole === null || $whole <= 0 ? null : intdiv(max(0, $part) * 100, $whole);
    }

    private static function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 250);
    }
}
