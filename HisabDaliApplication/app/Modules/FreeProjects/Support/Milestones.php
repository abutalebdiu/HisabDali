<?php

namespace App\Modules\FreeProjects\Support;

use App\Modules\FreeProjects\Models\FreeMilestone;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M47.01 The only writer of free_milestones: the parts of a project with a
 * price of their own, and the months of a project that is paid by the month.
 *
 *  - unbilled() is what may come on an invoice now: done and on none yet.
 *  - billed($ids, $invoiceId) ties them to an invoice, billed($ids, null)
 *    lets them go again (the draft was thrown away, the invoice taken back).
 *    Call it inside the transaction that writes the invoice.
 *  - One that stands on an invoice is not changed or taken away.
 *
 * Added by hand (batch 29).
 */
final class Milestones
{
    /** Done and not on an invoice yet. @return Collection<int, FreeMilestone> */
    public static function unbilled(FreeProject $project): Collection
    {
        return FreeMilestone::query()->withoutGlobalScope('business')->where('project_id', $project->getKey())->unbilled()->whereNotNull('done_on')
            ->orderByRaw('coalesce(month, done_on)')->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * Tie to an invoice, or let go with null. Ids that are no milestones are passed over.
     *
     * @param  list<string>  $ids
     *
     * @throws FreeException billed_already
     */
    public static function billed(array $ids, ?string $invoiceId): void
    {
        if ($ids === []) {
            return;
        }

        DB::transaction(function () use ($ids, $invoiceId) {
            $rows = FreeMilestone::query()->withoutGlobalScope('business')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

            if ($invoiceId !== null && ($taken = $rows->first(fn (FreeMilestone $m) => $m->invoice_id !== null && $m->invoice_id !== $invoiceId)) !== null) {
                throw new FreeException('billed_already', ['what' => $taken->name]);
            }

            FreeMilestone::query()->withoutGlobalScope('business')->whereIn('id', $rows->modelKeys())->update(['invoice_id' => $invoiceId, 'updated_at' => now()]);
        });
    }

    /**
     * Lines for Invoices::draft(): one for each milestone.
     *
     * @param  iterable<FreeMilestone>  $rows
     * @return list<array<string, mixed>>
     */
    public static function lines(iterable $rows): array
    {
        return collect($rows)->map(fn (FreeMilestone $m) => ['words' => $m->name, 'qty' => '1', 'price_minor' => $m->price_minor, 'source' => 'milestone', 'source_ids' => [(string) $m->getKey()]])->values()->all();
    }

    /** @param array<string, mixed> $data name, due_on, price_minor, form_key @throws FreeException over, too_many */
    public static function add(FreeProject $project, array $data, string $userId): FreeMilestone
    {
        return DB::transaction(function () use ($project, $data, $userId) {
            $row = self::open($project);

            if (filled($data['form_key'] ?? null) && ($old = FreeMilestone::query()->withoutGlobalScope('business')->where('project_id', $row->getKey())->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            if (FreeMilestone::query()->withoutGlobalScope('business')->where('project_id', $row->getKey())->count() >= (int) FreeSettings::get('milestones_max')) {
                throw new FreeException('milestones_max', [], 'name');
            }

            $milestone = (new FreeMilestone)->forceFill(['business_id' => $row->business_id, 'project_id' => $row->getKey(), 'name' => $data['name'], 'due_on' => $data['due_on'] ?? null, 'price_minor' => (int) $data['price_minor'], 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId]);
            $milestone->save();
            self::log($row, 'milestone_added', $milestone, [], self::facts($milestone));

            return $milestone;
        });
    }

    /** @param array<string, mixed> $data name, due_on, price_minor @throws FreeException over, billed_already */
    public static function change(FreeMilestone $milestone, array $data): FreeMilestone
    {
        return DB::transaction(function () use ($milestone, $data) {
            [$project, $row] = self::free($milestone);
            $before = self::facts($row);
            $row->forceFill(['name' => $data['name'], 'due_on' => $data['due_on'] ?? null, 'price_minor' => (int) $data['price_minor']])->save();
            $before !== self::facts($row) && self::log($project, 'milestone_changed', $row, $before, self::facts($row));

            return $row;
        });
    }

    /** Finished on a day (today when null), or not finished after all. @throws FreeException over, billed_already, day_late */
    public static function done(FreeMilestone $milestone, bool $done, ?string $on, string $userId): FreeMilestone
    {
        return DB::transaction(function () use ($milestone, $done, $on, $userId) {
            [$project, $row] = self::free($milestone);

            if (($row->done_on !== null) === $done) {
                return $row;
            }

            $on ??= FreeSettings::today();

            if ($done && $on > FreeSettings::today()) {
                throw new FreeException('day_late', [], 'on');
            }

            $before = self::facts($row);
            $row->forceFill(['done_on' => $done ? $on : null, 'done_by' => $done ? $userId : null])->save();
            self::log($project, $done ? 'milestone_done' : 'milestone_undone', $row, $before, self::facts($row));

            return $row;
        });
    }

    /** @throws FreeException over, billed_already */
    public static function remove(FreeMilestone $milestone): void
    {
        DB::transaction(function () use ($milestone) {
            [$project, $row] = self::free($milestone);
            self::log($project, 'milestone_removed', $row, self::facts($row), []);
            $row->delete();
        });
    }

    /** The months of a project paid by the month that stand on no row yet: first day of the month, from the start until this month (or the day it was handed over). @return list<string> */
    public static function monthsToBill(FreeProject $project): array
    {
        if ($project->kind !== FreeProject::MONTHLY || $project->price_minor === null || $project->state === FreeProject::PLANNED || ! $project->isOpen()) {
            return [];
        }

        $there = FreeMilestone::query()->withoutGlobalScope('business')->where('project_id', $project->getKey())->whereNotNull('month')->pluck('month')->map(fn ($m) => CarbonImmutable::parse($m)->toDateString())->all();
        $end = $project->completed_on?->toDateString() ?? FreeSettings::today();
        $out = [];

        for ($month = CarbonImmutable::parse($project->starts_on->toDateString())->startOfMonth(); $month->toDateString() <= $end && count($out) < 60; $month = $month->addMonthNoOverflow()) {
            in_array($month->toDateString(), $there, true) || $out[] = $month->toDateString();
        }

        return $out;
    }

    /**
     * Rows for these months at the price of now, done; one row for a month, however often it is asked.
     *
     * @param  list<string>  $months  first days, from monthsToBill()
     * @return Collection<int, FreeMilestone>
     *
     * @throws FreeException over
     */
    public static function addMonths(FreeProject $project, array $months, string $userId): Collection
    {
        return DB::transaction(function () use ($project, $months, $userId) {
            $row = self::open($project);
            $made = new Collection;

            foreach (array_intersect(self::monthsToBill($row), $months) as $month) {
                $day = CarbonImmutable::parse($month);
                $last = min($day->endOfMonth()->toDateString(), FreeSettings::today());
                $milestone = (new FreeMilestone)->forceFill(['business_id' => $row->business_id, 'project_id' => $row->getKey(), 'name' => mb_substr($row->name.': '.self::monthName($day, $row->isForeign() ? 'en' : 'bn'), 0, 150), 'price_minor' => (int) $row->price_minor,
                    'month' => $month, 'due_on' => $day->endOfMonth()->toDateString(), 'done_on' => $last, 'done_by' => $userId, 'created_by' => $userId]);
                $milestone->save();
                $made->push($milestone);
            }

            return $made;
        });
    }

    /** "ডিসেম্বর ২০২৬". */
    public static function monthName(CarbonImmutable $day, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $locale === 'en' ? $day->locale('en')->translatedFormat('F Y') : __('free_projects.months.'.$day->month, [], 'bn').' '.strtr($day->format('Y'), ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    private static function open(FreeProject $project): FreeProject
    {
        $row = Projects::lock($project)->load('operation');

        return $row->isOpen() ? $row : throw new FreeException('over', ['state' => $row->stateLabel()]);
    }

    /** The project and the milestone, both locked, when it may still change. @return array{0: FreeProject, 1: FreeMilestone} */
    private static function free(FreeMilestone $milestone): array
    {
        $project = self::open($milestone->project);
        $row = FreeMilestone::query()->withoutGlobalScope('business')->whereKey($milestone->getKey())->lockForUpdate()->first() ?? throw new FreeException('milestone_gone');

        return $row->isBilled() ? throw new FreeException('billed_already', ['what' => $row->name]) : [$project, $row];
    }

    /** @return array<string, mixed> */
    private static function facts(FreeMilestone $row): array
    {
        return ['milestone' => $row->name, 'due_on' => $row->due_on?->toDateString(), 'price' => Fx::plain($row->price_minor), 'done_on' => $row->done_on?->toDateString()];
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after */
    private static function log(FreeProject $project, string $event, FreeMilestone $row, array $before, array $after): void
    {
        Audit::record('service.freelance.project.'.$event, $project, summary: __('free_projects.audit.'.$event, ['name' => $project->auditLabel(), 'what' => $row->name], 'bn'), changes: Audit::compare($before, $after), business: (string) $project->business_id);
    }
}
