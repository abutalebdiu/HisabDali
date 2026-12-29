<?php

namespace App\Modules\EduBatches\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\VoucherLine;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Operations\Support\Operations;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M74.01 The only writer of edu_batches. A batch is one group of edu_groups
 * (name, seats, who is in it: EduStudents) and one operation (coaching_batch,
 * CY) that fees and later costs name.
 *
 *   planned    students are taken, lessons can be written
 *   running    its first day is here
 *   finished   over: its students left it on that day, its lessons end; goes on again with a word
 *   cancelled  called off while no student and no money was there; can come back
 *
 * Lock: the writers of the house one after the other (EduSettings::lock), then
 * the batch. Added by hand (batch 43).
 */
final class Batches
{
    /** @return Builder<EduBatch> */
    public static function query(Business $b, string $house = Houses::COACHING): Builder
    {
        return EduBatch::query()->withoutGlobalScope('business')->where('edu_batches.business_id', $b->getKey())->whereHas('group', fn ($q) => $q->where('house', $house))->with(['group', 'operation']);
    }

    /** One of this centre, or 404. */
    public static function find(Business $b, string $id, string $house = Houses::COACHING): EduBatch
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b, $house)->findOrFail($id);
    }

    /** The batch of a group of EduStudents. */
    public static function ofGroup(Business $b, string $groupId, string $house = Houses::COACHING): ?EduBatch
    {
        return Str::isUuid($groupId) ? self::query($b, $house)->where('group_id', $groupId)->first() : null;
    }

    /**
     * A new batch. When its first day is here it runs at once. The same
     * form_key once more gives the batch that is there already.
     *
     * @param  array<string, mixed>  $data  form_key (uuid), name, subject, starts_on, ends_on, seats
     *
     * @throws BatchException ends_before|EduException same_group, groups_max
     */
    public static function create(Business $b, array $data, string $userId, string $house = Houses::COACHING): EduBatch
    {
        return DB::transaction(function () use ($b, $data, $userId, $house) {
            EduSettings::lock($b, $house);
            $again = self::query($b, $house)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $row = self::row($data);
            $operation = Operations::create($b, $house === Houses::TUTOR ? Operation::TUITION : Operation::COACHING_BATCH, ['title' => mb_substr((string) $data['name'], 0, 100), 'planned_start_on' => $row['starts_on'], 'planned_end_on' => $row['ends_on']], $userId);
            $group = Groups::add($b, $house, ['name' => (string) $data['name'], 'seats' => $data['seats'] ?? null, 'operation_id' => (string) $operation->getKey()], $userId);
            $batch = new EduBatch;
            $batch->forceFill(['business_id' => $b->getKey(), 'group_id' => $group->getKey(), 'operation_id' => $operation->getKey(), 'state' => EduBatch::PLANNED, 'form_key' => $data['form_key'], 'created_by' => $userId] + $row)->save();
            $batch->setRelation('group', $group)->setRelation('operation', $operation);
            Audit::record(self::audited($batch).'created', $batch, summary: (string) Houses::say($house, 'coaching_batches.audit.created', ['name' => $batch->name()], 'bn'), business: $b);
            $row['starts_on'] <= Lessons::today() && self::to($batch, EduBatch::RUNNING, null, $row['starts_on']);

            return $batch;
        });
    }

    /** @param array<string, mixed> $data as create(), without form_key @throws BatchException closed, ends_before, start_ahead, start_after (Lessons)|EduException same_group */
    public static function change(EduBatch $given, array $data): EduBatch
    {
        return DB::transaction(function () use ($given, $data) {
            $batch = self::lock($given);
            $batch->isOpen() || throw new BatchException('closed');
            $row = self::row($data);

            if ($batch->isRunning() && $row['starts_on'] > Lessons::today()) {
                throw new BatchException('start_ahead', [], 'starts_on');
            }

            Lessons::startFrom($batch, $row['starts_on']);
            $was = $batch->name();
            $group = Groups::change($batch->group, ['name' => (string) $data['name'], 'seats' => $data['seats'] ?? null]);
            $batch->setRelation('group', $group);
            $batch->forceFill($row);
            $changed = array_keys($batch->getDirty());
            $batch->save();
            $batch->operation->forceFill(['title' => mb_substr($group->name, 0, 100), 'planned_start_on' => $row['starts_on'], 'planned_end_on' => $row['ends_on'], 'starts_on' => $row['starts_on']])->save();
            $was === $batch->name() || Lessons::rename($batch);
            $changed === [] || Audit::record(self::audited($batch).'updated', $batch, summary: (string) Houses::say(self::house($batch), 'coaching_batches.audit.updated', ['name' => $batch->name()], 'bn'), meta: ['fields' => $changed], business: (string) $batch->business_id);

            return $batch;
        });
    }

    /** The batch begins. A planned day that lies ahead becomes today. @throws BatchException not_planned */
    public static function start(EduBatch $given): EduBatch
    {
        return DB::transaction(function () use ($given) {
            $batch = self::lock($given);
            $batch->state === EduBatch::PLANNED || throw new BatchException('not_planned');
            $day = min($batch->starts_on->toDateString(), Lessons::today());
            $batch->forceFill(['starts_on' => $day]);
            self::to($batch, EduBatch::RUNNING, null, $day);

            return $batch;
        });
    }

    /** Planned batches whose first day has come begin by themselves (console, every morning). @return int how many */
    public static function startDue(?string $day = null): int
    {
        $n = 0;

        foreach (EduBatch::query()->withoutGlobalScope('business')->where('state', EduBatch::PLANNED)->where('starts_on', '<=', $day ?? Lessons::today())->whereIn('business_id', DB::table('businesses')->where('status', 'active')->select('id'))->orderBy('id')->get() as $batch) {
            try {
                self::start($batch);
                $n++;
            } catch (BatchException) {
                // Somebody was quicker.
            }
        }

        return $n;
    }

    /**
     * The batch is over. Its students leave it on that day (they stay students
     * of the centre, what is owed stays owed), its lessons end.
     *
     * @throws BatchException not_running, future, before_start, students_left (asks)|EduException
     */
    public static function finish(EduBatch $given, string $day, bool $same = false): EduBatch
    {
        return DB::transaction(function () use ($given, $day, $same) {
            $batch = self::lock($given);
            $batch->isRunning() || throw new BatchException('not_running');
            $day <= Lessons::today() || throw new BatchException('future', [], 'day');
            $day >= $batch->starts_on->toDateString() || throw new BatchException('before_start', ['day' => Display::date($batch->starts_on)], 'day');
            $in = EduEnrolment::query()->withoutGlobalScope('business')->where('group_id', $batch->group_id)->whereNull('until_on')->count();
            $in === 0 || $same || throw new BatchException('students_left', ['n' => Display::number($in)], 'same', true);
            Students::endGroup(Business::query()->findOrFail($batch->business_id), self::house($batch), (string) $batch->group_id, $day);
            $batch->setRelation('group', Groups::close($batch->group));
            Lessons::end($batch, $day);
            self::to($batch, EduBatch::FINISHED, null, $day);

            return $batch;
        });
    }

    /**
     * Finished too early: it goes on, its lessons too, and with $students who
     * was in it until the last day is in it again from the day after. Called
     * off by mistake: planned again.
     *
     * @throws BatchException open, reason|EduException same_group
     */
    public static function reopen(EduBatch $given, ?string $reason, bool $students, string $userId): EduBatch
    {
        return DB::transaction(function () use ($given, $reason, $students, $userId) {
            $batch = self::lock($given);
            $batch->isOpen() && throw new BatchException('open');
            $reason = self::why($reason);
            [$last, $finished] = [$batch->closed_on?->toDateString(), $batch->state === EduBatch::FINISHED];
            $batch->setRelation('group', Groups::reopen($batch->group));
            Lessons::resume($batch);
            self::to($batch, $finished ? EduBatch::RUNNING : EduBatch::PLANNED, $reason);

            if ($finished && $students && $last !== null) {
                $next = CarbonImmutable::parse($last)->addDay()->toDateString();

                foreach (EduEnrolment::query()->withoutGlobalScope('business')->where('group_id', $batch->group_id)->where('until_on', $last)->where('why', 'ended')->with('student')->orderBy('id')->get() as $row) {
                    $row->student->isHere() && Students::join($row->student, (string) $batch->group_id, $next, $row->roll, $userId, true);
                }
            }

            return $batch;
        });
    }

    /** It will not take place. Only while no student was in it and no money names it; else it is finished. @throws BatchException not_open, used, why */
    public static function cancel(EduBatch $given, ?string $reason): EduBatch
    {
        return DB::transaction(function () use ($given, $reason) {
            $batch = self::lock($given);
            $batch->isOpen() || throw new BatchException('closed');
            self::isUsed($batch) && throw new BatchException('used');
            $reason = self::why($reason);
            $batch->setRelation('group', Groups::close($batch->group));
            Lessons::end($batch, $batch->starts_on->subDay()->toDateString());
            // The operation goes from planned to cancelled only.
            $batch->isRunning() && Operations::transition($batch->operation, 'planned', null, $reason, true);
            self::to($batch, EduBatch::CANCELLED, $reason);

            return $batch;
        });
    }

    /** Whose batch it is: a coaching centre's or a tutor's. */
    public static function house(EduBatch $batch): string
    {
        return (string) $batch->group->house;
    }

    /** A student is or was in it, or money names it. */
    public static function isUsed(EduBatch $batch): bool
    {
        return EduEnrolment::query()->withoutGlobalScope('business')->where('group_id', $batch->group_id)->exists()
            || (Schema::hasTable('edu_charges') && DB::table('edu_charges')->where('business_id', $batch->business_id)->where('group_id', $batch->group_id)->exists())
            || VoucherLine::query()->withoutGlobalScope('business')->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')->where('vouchers.business_id', $batch->business_id)
                ->where(fn ($q) => $q->where('vouchers.operation_id', $batch->operation_id)->orWhere('voucher_lines.operation_id', $batch->operation_id))->exists();
    }

    /** What a list says about seats. @return ?int free places, less than 0 when more are in it; null when no number was given */
    public static function free(EduBatch $batch, int $in): ?int
    {
        return $batch->group->seats === null ? null : $batch->group->seats - $in;
    }

    /** The owner deletes the account: words of the closed centres go (why a batch was called off, why a lesson was off). */
    public static function forget(string $userId): void
    {
        $mine = fn () => DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('edu_batches')->whereIn('business_id', $mine())->update(['reason' => null, 'updated_at' => now()]);
        DB::table('edu_days_off')->whereIn('business_id', $mine())->delete();
        DB::table('schedules')->whereIn('business_id', $mine())->where('schedule_type', Lessons::TYPE)->update(['attributes' => DB::raw("attributes - 'off'"), 'updated_at' => now()]);
    }

    private static function audited(EduBatch $batch): string
    {
        return self::house($batch) === Houses::TUTOR ? 'education.tutor.tuition.' : 'education.coaching.batch.';
    }

    /** A word of at least three letters. @throws BatchException reason */
    private static function why(?string $reason): string
    {
        $reason = mb_substr(Str::squish((string) $reason), 0, 300);

        return mb_strlen($reason) >= 3 ? $reason : throw new BatchException('reason', [], 'reason');
    }

    /** @param array<string, mixed> $data @return array{subject: ?string, starts_on: string, ends_on: ?string} @throws BatchException ends_before */
    private static function row(array $data): array
    {
        $ends = blank($data['ends_on'] ?? null) ? null : (string) $data['ends_on'];
        $ends !== null && $ends < (string) $data['starts_on'] && throw new BatchException('ends_before', [], 'ends_on');

        return ['subject' => blank($data['subject'] ?? null) ? null : mb_substr(Str::squish((string) $data['subject']), 0, 80), 'starts_on' => (string) $data['starts_on'], 'ends_on' => $ends];
    }

    private static function lock(EduBatch $batch): EduBatch
    {
        EduSettings::lock((string) $batch->business_id, self::house($batch));

        return EduBatch::query()->withoutGlobalScope('business')->with(['group', 'operation'])->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function to(EduBatch $batch, string $state, ?string $reason, ?string $day = null): void
    {
        $batch->forceFill(['state' => $state, 'reason' => $reason, 'closed_on' => $batch->state !== $state && in_array($state, [EduBatch::FINISHED, EduBatch::CANCELLED], true) ? ($day ?? Lessons::today()) : null])->save();
        Operations::transition($batch->operation, EduBatch::OPERATION[$state], $day, $reason, true);
        Audit::record(self::audited($batch).$state, $batch, summary: (string) Houses::say(self::house($batch), 'coaching_batches.audit.'.$state, ['name' => $batch->name()], 'bn'), business: (string) $batch->business_id);
    }
}
