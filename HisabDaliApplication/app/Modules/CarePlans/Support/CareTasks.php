<?php

namespace App\Modules\CarePlans\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\CarePlans\Models\CareTask;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Care;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\Records;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M57.03, M58.04 What has to be given to a flock or an animal, and when. The
 * only writer of care_tasks. An open task is a schedule of type care_task
 * with one date (M41.03), so the list of tasks and the calendar know it; the
 * morning notice is CareNews, once a day.
 *
 *  - give() writes the record of the animal (Records: money, stock, days not
 *    to sell) and answers the task with it. A task of every so many days then
 *    makes the next one.
 *  - The record is taken back, here or on its own page: undone() opens the
 *    task again and takes the next one away while nobody has touched it.
 *  - The flock is finished or the cow gone: refresh() lets the tasks rest;
 *    they come back with her.
 *  - Lock order: unit (in the order of their ids), then the task.
 *
 * Added by hand (batch 35).
 */
final class CareTasks
{
    public const TYPE = 'care_task';

    /**
     * One new day. Inside the caller's transaction, with the unit locked.
     *
     * @internal
     *
     * @param  array<string, mixed>  $row
     */
    public static function make(LivestockUnit $unit, ?LivestockBatch $batch, array $row, ?string $userId): CareTask
    {
        $task = new CareTask;
        $task->forceFill($row + ['business_id' => $unit->business_id, 'livestock_unit_id' => $unit->getKey(), 'livestock_batch_id' => $batch?->getKey(), 'rests' => ! self::there($unit, $batch), 'created_by' => $userId]);
        $task->setRelation('unit', $unit)->setRelation('batch', $batch);
        $task->save();
        self::plan($task);

        return $task;
    }

    /**
     * Added by hand: one day, a course of medicine (a task for each day), or
     * every so many days; for one flock or for one or more animals.
     *
     * @param  Collection<int, LivestockUnit>  $units
     * @param  array<string, mixed>  $data  form_key, kind, name, how, note, due_on, days, every, every_unit, remind_days
     *
     * @throws CareException gone, course_repeat
     */
    public static function add(Collection $units, ?LivestockBatch $batch, array $data, ?string $userId): int
    {
        return DB::transaction(function () use ($units, $batch, $data, $userId) {
            $n = max(1, min((int) CareSettings::get('course_max'), (int) ($data['days'] ?? 1)));
            $every = ((int) ($data['every'] ?? 0)) ?: null;

            if ($n > 1 && $every !== null) {
                throw new CareException('course_repeat', [], 'every');
            }

            $line = 0;

            foreach ($units->sortBy(fn (LivestockUnit $u) => (string) $u->getKey())->values() as $unit) {
                $row = Heads::lock($unit);

                if ($line === 0 && CareTask::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $data['form_key'])->exists()) {
                    return 0;
                }
                if (! self::there($row, $batch)) {
                    throw new CareException('gone', [], 'who');
                }

                for ($i = 0; $i < $n; $i++) {
                    self::make($row, $batch, [
                        'kind' => $data['kind'], 'name' => $data['name'], 'how' => ($data['how'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null, 'due_on' => CareWords::after((string) $data['due_on'], $i, 'day'),
                        'every' => $every, 'every_unit' => $data['every_unit'] ?? 'day', 'remind_days' => $n > 1 ? 0 : (int) ($data['remind_days'] ?? CareSettings::get('remind_days')), 'form_key' => $data['form_key'], 'line_no' => $line++,
                    ], $userId);
                }
            }

            return $line;
        });
    }

    /**
     * It was given: the record is written and the task answered. With several
     * animals one record each and one cost, shared alike (Records::writeMany).
     * Without a task it is only written; an open day of the same name near it
     * is answered all the same.
     *
     * @param  Collection<int, CareTask>  $tasks  tasks he pressed on; may be empty
     * @param  Collection<int, LivestockUnit>  $units
     * @param  array<string, mixed>  $data  kind (of a plan), and all of Records::write(); every, every_unit: again after so long
     * @return Collection<int, LivestockRecord>
     *
     * @throws CareException not_open; and those of Livestock, Vouchers, Stock and Lots
     */
    public static function give(Collection $tasks, Collection $units, ?LivestockBatch $batch, array $data, ?string $userId): Collection
    {
        return DB::transaction(function () use ($tasks, $units, $batch, $data, $userId) {
            $kind = CareWords::RECORDS[$data['kind']];
            $units->sortBy(fn (LivestockUnit $u) => (string) $u->getKey())->each(fn (LivestockUnit $u) => Heads::lock($u));
            $before = LivestockRecord::query()->withoutGlobalScope('business')->where('business_id', $units->first()?->business_id)->where('form_key', $data['form_key'])->orderBy('line_no')->get();

            if ($before->isNotEmpty()) {
                return $before[0]->isCancelled() ? throw new LivestockException('cancelled', [], 'done_on') : $before;
            }

            $open = CareTask::query()->withoutGlobalScope('business')->whereIn('id', $tasks->pluck('id')->all())->lockForUpdate()->get()->filter->isOpen()->keyBy(fn (CareTask $t) => (string) $t->livestock_unit_id);

            if ($open->count() !== $tasks->count()) {
                throw new CareException('not_open', [], 'tasks');
            }

            $kind === 'note' && $data['note'] = mb_substr(trim($data['name'].(filled($data['note'] ?? null) ? ': '.$data['note'] : '')), 0, 500);
            $records = $units->count() === 1 ? collect([Records::write($units->first(), $batch, $kind, $data, $userId)]) : Records::writeMany($units, $kind, $data, null, $userId);
            $near = CareWords::after((string) $data['done_on'], (int) CareSettings::get('answer_ahead_days'), 'day');
            $alike = CareTask::query()->withoutGlobalScope('business')->waiting()->whereIn('livestock_unit_id', $units->pluck('id')->all())->where('livestock_batch_id', $batch?->getKey())->where('kind', $data['kind'])->where('due_on', '<=', $near)->orderBy('due_on')->lockForUpdate()->get()
                ->filter(fn (CareTask $t) => CareWords::key($t->name) === CareWords::key((string) $data['name']))->groupBy(fn (CareTask $t) => (string) $t->livestock_unit_id);
            $rows = $units->keyBy(fn (LivestockUnit $u) => (string) $u->getKey());

            foreach ($records as $record) {
                $id = (string) $record->livestock_unit_id;
                $task = $open[$id] ?? ($alike[$id] ?? collect())->first();

                if ($task === null) {
                    if (((int) ($data['every'] ?? 0)) < 1) {
                        continue;
                    }

                    // Nobody had planned it, and he wants it again: this record stands as the first of the row.
                    $task = self::make($rows[$id], $batch, ['kind' => $data['kind'], 'name' => $data['name'], 'due_on' => $data['done_on'], 'every' => (int) $data['every'], 'every_unit' => $data['every_unit'] ?? 'day', 'state' => CareTask::DONE, 'livestock_record_id' => $record->getKey(), 'of_record' => true], $userId);
                } else {
                    $task->setRelation('unit', $rows[$id])->setRelation('batch', $batch);
                    $task->forceFill(['state' => CareTask::DONE, 'livestock_record_id' => $record->getKey()])->save();
                    self::plan($task);
                }

                self::again($task, (string) $data['done_on'], $userId);
            }

            return $records;
        });
    }

    /**
     * Another day for this one; with $rest all open days of this flock or
     * animal from it on move by the same number of days.
     *
     * @throws CareException not_open
     */
    public static function move(CareTask $task, string $day, bool $rest = false): int
    {
        return DB::transaction(function () use ($task, $day, $rest) {
            $row = self::hold($task);
            $by = (int) $row->due_on->startOfDay()->diffInDays(\Carbon\CarbonImmutable::parse($day), false);

            if ($by === 0) {
                return 0;
            }

            $all = $rest ? self::of($row->batch ?? $row->unit)->where('due_on', '>=', $row->due_on->toDateString())->lockForUpdate()->get() : collect([$row]);

            foreach ($all as $one) {
                $one->setRelation('unit', $row->unit)->setRelation('batch', $row->batch);
                $one->forceFill(['due_on' => CareWords::after($one->due_on->toDateString(), $by, 'day')])->save();
                self::plan($one);
            }

            return $all->count();
        });
    }

    /**
     * It is not given this time; one that comes again and again goes on unless
     * $stop says that it is over.
     *
     * @throws CareException not_open
     */
    public static function drop(CareTask $task, bool $stop, ?string $userId): void
    {
        DB::transaction(function () use ($task, $stop, $userId) {
            $row = self::hold($task);
            $row->forceFill(['state' => CareTask::DROPPED])->save();
            self::plan($row);
            $stop || self::again($row, $row->due_on->toDateString(), $userId);
        });
    }

    /** A dropped one is needed after all; the one that came after it goes while nobody has touched it. */
    public static function restore(CareTask $task): void
    {
        DB::transaction(function () use ($task) {
            Heads::lock($task->unit);
            $row = CareTask::query()->withoutGlobalScope('business')->with(['unit.asset', 'batch.operation'])->whereKey($task->getKey())->lockForUpdate()->firstOrFail();

            if ($row->state === CareTask::DROPPED) {
                self::takeNext($row);
                $row->forceFill(['state' => CareTask::OPEN, 'rests' => ! self::there($row->unit, $row->batch)])->save();
                self::plan($row);
            }
        });
    }

    /**
     * These records were taken back (Livestock\Support\Records::cancel):
     * their tasks are open again.
     *
     * @internal inside its transaction, with the units locked
     *
     * @param  list<string>  $recordIds
     */
    public static function undone(array $recordIds): void
    {
        foreach (CareTask::query()->withoutGlobalScope('business')->whereIn('livestock_record_id', $recordIds)->where('state', CareTask::DONE)->with(['unit.asset', 'batch.operation'])->orderBy('id')->lockForUpdate()->get() as $task) {
            self::takeNext($task);

            if ($task->of_record) {
                self::erase($task);

                continue;
            }

            $task->forceFill(['state' => CareTask::OPEN, 'livestock_record_id' => null, 'rests' => ! self::there($task->unit, $task->batch)])->save();
            self::plan($task);
        }
    }

    /** The flock is finished or runs again, the animal is gone or back (Livestock\Support\Care). */
    public static function refresh(LivestockUnit|LivestockBatch $of): void
    {
        $batch = $of instanceof LivestockBatch ? $of : null;
        $unit = $batch?->unit ?? $of;
        $rests = ! self::there($unit, $batch);

        foreach (self::of($of)->get() as $task) {
            $task->setRelation('unit', $unit->loadMissing('asset'))->setRelation('batch', $batch);
            $task->forceFill(['rests' => $rests])->save();
            self::plan($task);
        }
    }

    // --------------------------------------------------------------- reading

    /** Open days of a flock or an animal. @return Builder<CareTask> */
    public static function of(LivestockUnit|LivestockBatch $of): Builder
    {
        return CareTask::query()->withoutGlobalScope('business')->where('care_tasks.state', CareTask::OPEN)->when($of instanceof LivestockBatch, fn ($q) => $q->where('livestock_batch_id', $of->getKey()), fn ($q) => $q->where('livestock_unit_id', $of->getKey())->whereNull('livestock_batch_id'))->orderBy('due_on')->orderBy('created_at')->orderBy('line_no');
    }

    /**
     * What is due up to a day, the oldest first; the same thing on the same day
     * for several animals is one row.
     *
     * @return Collection<int, object{tasks: Collection<int, CareTask>, first: CareTask, due_on: string, late: bool, n: int, who: string}>
     */
    public static function due(Business $business, string $until, ?LivestockBatch $of = null): Collection
    {
        $today = CareSettings::today();

        return CareTask::query()->withoutGlobalScope('business')->where('care_tasks.business_id', $business->getKey())->waiting()->where('due_on', '<=', $until)->when($of, fn ($q) => $q->where('livestock_batch_id', $of->getKey()))
            ->with(['unit.asset', 'batch.operation'])->orderBy('due_on')->orderBy('created_at')->orderBy('line_no')->get()
            ->groupBy(fn (CareTask $t) => $t->livestock_batch_id !== null ? 'b'.$t->getKey() : $t->due_on->toDateString().'|'.$t->kind.'|'.CareWords::key($t->name))
            ->map(fn (Collection $tasks) => (object) [
                'tasks' => $tasks->sortBy(fn (CareTask $t) => $t->unit->asset->name)->values(), 'first' => $tasks->first(), 'due_on' => $tasks->first()->due_on->toDateString(), 'late' => $tasks->first()->due_on->toDateString() < $today, 'n' => $tasks->count(),
                'who' => $tasks->count() === 1 ? $tasks->first()->who() : (string) __('care_plans.animals', ['n' => Display::number($tasks->count())]),
            ])->values();
    }

    /** The next open day of many flocks or animals. @param 'livestock_unit_id'|'livestock_batch_id' $by @param list<string> $ids @return array<string, CareTask> */
    public static function nextMany(string $by, array $ids): array
    {
        return $ids === [] ? [] : CareTask::query()->withoutGlobalScope('business')->waiting()->whereIn($by, $ids)->when($by === 'livestock_unit_id', fn ($q) => $q->whereNull('livestock_batch_id'))->orderByDesc('due_on')->orderByDesc('created_at')->get()->keyBy(fn (CareTask $t) => (string) $t->{$by})->all();
    }

    /**
     * Next days that were typed on the record of a vaccine or worming itself
     * (M30.02), for what is still there; they have their own page and notice.
     *
     * @return Collection<int, LivestockRecord>
     */
    public static function typed(Business $business, string $until): Collection
    {
        return Care::due()->where('business_id', $business->getKey())->whereIn('kind', ['vaccine', 'worming'])->where('next_on', '<=', $until)->with(['unitRow.asset', 'batch.operation'])->orderBy('next_on')->get()
            ->filter(fn (LivestockRecord $r) => $r->batch !== null ? $r->batch->isRunning() : $r->unitRow->asset->status === \App\Models\Asset::ACTIVE)->values();
    }

    // ----------------------------------------------------------------- steps

    /** The next one of a row, once. */
    private static function again(CareTask $task, string $from, ?string $userId): void
    {
        if ($task->every === null || CareTask::query()->withoutGlobalScope('business')->where('after_task_id', $task->getKey())->exists()) {
            return;
        }

        self::make($task->unit, $task->batch, [
            'care_plan_id' => $task->care_plan_id, 'care_plan_step_id' => $task->care_plan_step_id, 'kind' => $task->kind, 'name' => $task->name, 'how' => $task->how, 'note' => $task->note,
            'due_on' => CareWords::after($from, $task->every, $task->every_unit), 'every' => $task->every, 'every_unit' => $task->every_unit, 'remind_days' => $task->remind_days, 'after_task_id' => $task->getKey(),
        ], $userId);
    }

    private static function takeNext(CareTask $task): void
    {
        $next = CareTask::query()->withoutGlobalScope('business')->where('after_task_id', $task->getKey())->first();
        $next?->isOpen() && self::erase($next->setRelation('unit', $task->unit)->setRelation('batch', $task->batch));
    }

    private static function erase(CareTask $task): void
    {
        $task->forceFill(['state' => CareTask::DROPPED]);
        self::plan($task);
        $task->delete();
    }

    private static function hold(CareTask $task): CareTask
    {
        Heads::lock($task->unit);
        $row = CareTask::query()->withoutGlobalScope('business')->with(['unit.asset', 'batch.operation'])->whereKey($task->getKey())->lockForUpdate()->first();

        return $row?->isOpen() ? $row : throw new CareException('not_open', [], 'tasks');
    }

    /** Is the animal there, or does the flock run? */
    private static function there(LivestockUnit $unit, ?LivestockBatch $batch): bool
    {
        return $batch !== null ? $batch->runsNow() : (! $unit->isAnimal() || Heads::of($unit)->alive > 0);
    }

    /** The schedule in line with the task, whatever happened. */
    private static function plan(CareTask $task): void
    {
        $wanted = $task->isOpen() && ! $task->rests;
        $schedule = $task->schedule_id === null ? null : Schedule::query()->withoutGlobalScope('business')->find($task->schedule_id);

        if ($schedule === null && ! $wanted) {
            return;
        }

        $day = $task->due_on->toDateString();
        $schedule ??= new Schedule;
        $schedule->forceFill([
            'business_id' => $task->business_id, 'schedule_type' => self::TYPE, 'title' => mb_substr($task->name, 0, 120), 'asset_id' => $task->unit->asset_id, 'operation_id' => $task->batch?->operation_id, 'rule' => ['freq' => 'once'], 'starts_on' => $day,
            'remind_before_days' => $task->remind_days, 'attributes' => ['care_task_id' => (string) $task->getKey(), 'generate_from' => $day], 'status' => $wanted ? Schedule::ACTIVE : ($task->state === CareTask::DONE ? Schedule::COMPLETED : Schedule::CANCELLED),
        ]);
        $schedule->exists || $schedule->created_by = $task->created_by;
        $schedule->save();
        $task->schedule_id === null && $task->forceFill(['schedule_id' => $schedule->getKey()])->save();
        $dates = fn () => DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey());
        $open = [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED];

        if ($wanted) {
            $dates()->where('due_on', '!=', $day)->delete();
            $dates()->where('due_on', $day)->whereNotIn('status', $open)->update(['status' => ScheduleEngine::reopenStatus($day), 'done_on' => null, 'updated_at' => now()]);
            ScheduleEngine::generate($schedule);

            return;
        }

        $task->state === CareTask::DONE
            ? $dates()->whereIn('status', $open)->update(['status' => ScheduleOccurrence::DONE, 'done_on' => LivestockRecord::query()->withoutGlobalScope('business')->whereKey($task->livestock_record_id)->value('done_on')?->toDateString() ?? $day, 'updated_at' => now()])
            : $dates()->whereIn('status', $open)->delete();
        ScheduleEngine::refreshNextDue($schedule);
    }
}
