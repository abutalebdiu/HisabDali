<?php

namespace App\Modules\Livestock\Support;

use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\CarePlans\Support\CareTasks;
use App\Modules\DairyBreeding\Support\Breeding;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Operations\Support\ScheduleEngine;
use Illuminate\Support\Facades\DB;

/**
 * M30.02 The next days of vaccines and worming and the expected day of a
 * birth, as schedules of type animal_care (M41.03): one schedule with one
 * date per record, so the morning news and the list of tasks know them.
 * plan() brings it in line with the record, whatever happened. The days come
 * from the vet or the packet; nothing is proposed here. Inside the caller's
 * transaction. Added by hand (batch 25).
 */
final class Care
{
    public const TYPE = 'animal_care';

    /** Kinds of records that have a next day. */
    public const KINDS = ['vaccine', 'worming', 'breeding'];

    public static function plan(LivestockRecord $record): void
    {
        $day = $record->next_on?->toDateString();
        $wanted = $day !== null && ! $record->isCancelled() && $record->answered_by === null && $record->next_dropped_at === null && self::there($record);
        $schedule = $record->schedule_id === null ? null : Schedule::query()->withoutGlobalScope('business')->find($record->schedule_id);

        if ($schedule === null && ! $wanted) {
            return;
        }

        $schedule ??= new Schedule;
        $schedule->forceFill([
            'business_id' => $record->business_id,
            'schedule_type' => self::TYPE,
            'title' => mb_substr((string) __('livestock.care.'.$record->kind, ['name' => $record->detail('name', '')], 'bn'), 0, 120),
            'asset_id' => $record->unitRow->asset_id,
            'operation_id' => $record->batch?->operation_id,
            'rule' => ['freq' => 'once'],
            'starts_on' => $day ?? $schedule->starts_on?->toDateString(),
            'remind_before_days' => (int) $record->detail('remind_days', LivestockSettings::get('remind_days')),
            'attributes' => ['livestock_record_id' => (string) $record->getKey(), 'generate_from' => $day ?? $schedule->starts_on?->toDateString()],
            'status' => $wanted ? Schedule::ACTIVE : ($record->answered_by !== null ? Schedule::COMPLETED : Schedule::CANCELLED),
        ]);
        $schedule->exists || $schedule->created_by = $record->created_by;
        $schedule->save();

        if ($record->schedule_id === null) {
            $record->forceFill(['schedule_id' => $schedule->getKey()])->save();
        }

        $dates = fn () => DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey());
        $open = [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED];

        if ($wanted) {
            $dates()->where('due_on', '!=', $day)->delete();
            $dates()->where('due_on', $day)->whereNotIn('status', $open)->update(['status' => ScheduleEngine::reopenStatus($day), 'done_on' => null, 'updated_at' => now()]);
            ScheduleEngine::generate($schedule);

            return;
        }

        $answer = $record->answered_by === null ? null : LivestockRecord::query()->withoutGlobalScope('business')->find($record->answered_by);
        $answer === null ? $dates()->whereIn('status', $open)->delete()
            : $dates()->whereIn('status', $open)->update(['status' => ScheduleOccurrence::DONE, 'done_on' => $answer->done_on->toDateString(), 'updated_at' => now()]);
        ScheduleEngine::refreshNextDue($schedule);
    }

    /** The animal is gone or the batch is over: no more news of it. */
    public static function close(LivestockUnit|LivestockBatch $of): void
    {
        self::all($of);
    }

    /** It is back: the days that are still open come back too. */
    public static function open(LivestockUnit|LivestockBatch $of): void
    {
        self::all($of);
    }

    /**
     * Open days, the nearest first.
     *
     * @param  'livestock_unit_id'|'livestock_batch_id'  $by
     * @param  list<string>  $ids
     * @return \Illuminate\Support\Collection<int, LivestockRecord>
     */
    public static function next(string $by, array $ids): \Illuminate\Support\Collection
    {
        return self::due()->whereIn($by, $ids)->orderBy('next_on')->get();
    }

    /** Records whose next day nobody answered or dropped. @return \Illuminate\Database\Eloquent\Builder<LivestockRecord> */
    public static function due(): \Illuminate\Database\Eloquent\Builder
    {
        return LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereNotNull('next_on')->whereNull('answered_by')->whereNull('next_dropped_at');
    }

    private static function all(LivestockUnit|LivestockBatch $of): void
    {
        self::due()->where($of instanceof LivestockUnit ? 'livestock_unit_id' : 'livestock_batch_id', $of->getKey())->with(['unitRow', 'batch'])->get()->each(fn (LivestockRecord $r) => self::plan($r));
        // Batch 35 (M57.03): days of its plan of vaccines rest and come back with it.
        CareTasks::refresh($of);
        // Batch 35 (M58.03): and those of the breeding of a cow.
        Breeding::refresh($of);
    }

    /** Is the animal still there, or does the batch still run? */
    private static function there(LivestockRecord $record): bool
    {
        if ($record->livestock_batch_id !== null) {
            return $record->batch->runsNow();
        }

        return ! $record->unitRow->isAnimal() || Heads::of($record->unitRow)->alive > 0;
    }
}
