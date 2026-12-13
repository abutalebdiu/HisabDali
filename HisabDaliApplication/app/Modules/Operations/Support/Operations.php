<?php

namespace App\Modules\Operations\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M41.01 The operation service: create, change status, check that new
 * entries may be added, and delete (SRS R1 Part 3a M41.01). Added by hand.
 * Every type (crop cycle now; trip, rental booking, job card later) goes
 * through here, so numbering, the status flow, dates, closing schedules and
 * the audit log behave the same.
 *
 *     $op = Operations::create($business, 'crop_cycle', ['title' => …, 'planned_start_on' => …], $userId);
 *     Operations::transition($op, 'active', '2026-11-20');
 *     Operations::assertOpen($op);   // before any new activity, voucher or stock entry
 *
 * Type-specific work (crop calendar, cost true-up) is done by the type's
 * hook class (OperationSettings "hooks"), which may define
 * onTransition(Operation, from, to) and onActivity(Operation, Activity, event).
 */
final class Operations
{
    /**
     * Create an operation in its type's first status.
     *
     * @param  array<string, mixed>  $data  fillable columns; starts_on defaults to planned_start_on
     */
    public static function create(Business $business, string $type, array $data, ?string $userId = null, ?string $clientUuid = null): Operation
    {
        return DB::transaction(function () use ($business, $type, $data, $userId, $clientUuid) {
            $op = new Operation;
            $op->forceFill(['business_id' => $business->getKey()]);
            $op->fill($data);
            $op->operation_type = $type;
            $op->status = StatusFlow::for('operation', $type)->first();
            $op->starts_on ??= $op->planned_start_on ?? OperationSettings::today();
            $op->planned_start_on ??= $op->starts_on;
            $op->status_changed_at = now();
            $op->created_by = $userId;

            if ($clientUuid) {
                $op->client_uuid = $clientUuid;
            }

            $op->code = OperationCodes::next($business, $type, $op->starts_on);
            $op->save();

            return $op;
        });
    }

    /** Permission prefix of a type, "agri.crop_cycle.cycle" (core.operation.operation for others). */
    public static function permissionPrefix(string $type): string
    {
        return (string) (OperationSettings::get('permission_prefix.'.$type) ?: 'core.operation.operation');
    }

    /** Audit event prefix of a type, from its permission prefix. */
    public static function auditPrefix(string $type): string
    {
        return self::permissionPrefix($type);
    }

    public static function isClosed(Operation $operation): bool
    {
        return StatusFlow::for('operation', $operation->operation_type)->isFinal($operation->status)
            || in_array($operation->status, OperationSettings::finalStatuses(), true);
    }

    /** Refuse new entries on a completed or abandoned operation (FR-M41.01-06, MSG-M41.01-05). */
    public static function assertOpen(Operation $operation): void
    {
        if (self::isClosed($operation)) {
            throw new OperationException('operations.msg.closed', ['name' => $operation->title], 'operation_id');
        }
    }

    /**
     * Move an operation to another status.
     *
     *  - to the type's first non-planned status from planned ("active"): starts_on
     *    becomes the real start ($on, default today); after_start schedules move;
     *  - to a final status: ends_on = $on (not before starts_on); open
     *    schedules end (completed → completed, abandoned → cancelled) and
     *    their future dates go; completion_count +1 on completed; abandon
     *    needs a reason (MSG-M41.01-08);
     *  - out of a final status (reopen): ends_on cleared; needs a reason
     *    (MSG-M41.01-07); the hook undoes the completion true-up.
     *
     * The caller checks the permission (StatusFlow::permissionFor()).
     */
    public static function transition(Operation $operation, string $to, ?string $on = null, ?string $reason = null, bool $system = false): Operation
    {
        $from = (string) $operation->status;
        $flow = StatusFlow::for('operation', $operation->operation_type);
        $flow->check($from, $to);

        $reason = $reason !== null ? trim($reason) : null;
        [$min, $max] = OperationSettings::range('reason');
        $needsReason = $flow->isReopen($from, $to) || in_array($to, ['abandoned', 'cancelled'], true);

        if ($needsReason && ! $system && ($reason === null || mb_strlen($reason) < $min || mb_strlen($reason) > $max)) {
            throw new OperationException('operations.msg.reason_needed', ['min' => $min, 'max' => $max], 'reason');
        }

        $today = OperationSettings::today();
        $on = $on ? CarbonImmutable::parse($on)->toDateString() : $today;

        if ($on > $today) {
            throw new OperationException('operations.msg.future_date', [], 'on');
        }

        return DB::transaction(function () use ($operation, $from, $to, $on, $reason, $flow) {
            $operation->refresh();

            if ($operation->status !== $from) {
                throw OperationException::transition(StatusFlow::label($operation->operation_type, $operation->status), StatusFlow::label($operation->operation_type, $to));
            }

            $oldStart = $operation->starts_on?->toDateString();
            $changes = ['status' => [$from, $to]];

            if ($from === $flow->first() && ! $flow->isFinal($to)) {
                // Started: the real start date (BR-M06.01-07).
                $operation->starts_on = $on;
                $changes['starts_on'] = [$oldStart, $on];
            }

            if ($flow->isFinal($to)) {
                $start = $operation->starts_on?->toDateString();

                if ($start !== null && $on < $start && $from !== $flow->first()) {
                    throw new OperationException('operations.msg.end_before_start', ['date' => $start], 'on');
                }

                $operation->ends_on = $start !== null && $on < $start ? $start : $on;
                $operation->close_reason = $reason;
                $changes['ends_on'] = [null, $operation->ends_on->toDateString()];

                if ($to === 'completed') {
                    $operation->completion_count = (int) $operation->completion_count + 1;
                }
            }

            if ($flow->isReopen($from, $to)) {
                $changes['ends_on'] = [$operation->ends_on?->toDateString(), null];
                $operation->ends_on = null;
                $operation->close_reason = null;
            }

            $operation->status = $to;
            $operation->status_changed_at = now();
            $operation->version = (int) $operation->version + 1;
            $operation->save();

            if ($flow->isFinal($to)) {
                $closeAs = (string) (OperationSettings::get('close_schedule_status.'.$to) ?: 'cancelled');
                ScheduleEngine::closeForOperation($operation, $closeAs);
            }

            $newStart = $operation->starts_on?->toDateString();

            if ($oldStart !== null && $newStart !== null && $oldStart !== $newStart) {
                ScheduleEngine::startMoved($operation, $oldStart, $newStart);
            }

            self::hook($operation, 'onTransition', $from, $to, $oldStart);

            Audit::record(
                self::auditPrefix($operation->operation_type).'.'.($flow->isReopen($from, $to) ? 'reopened' : 'status_changed'),
                $operation,
                $operation->optionLabel().': '.StatusFlow::label($operation->operation_type, $from).' → '.StatusFlow::label($operation->operation_type, $to),
                $changes,
                array_filter(['reason' => $reason]),
                $operation->business_id,
            );

            return $operation;
        });
    }

    /**
     * A first activity on a planned operation starts it, dated by the
     * activity (FR-M06.01-12, BR-M06.01-07 (a)). Returns true when it did.
     */
    public static function autoStart(Operation $operation, string $on): bool
    {
        $rule = (array) OperationSettings::get('auto_start.'.$operation->operation_type);

        if (($rule['from'] ?? null) !== $operation->status || empty($rule['to'])) {
            return false;
        }

        $today = OperationSettings::today();
        self::transition($operation, (string) $rule['to'], min($on, $today), null, true);

        return true;
    }

    /** Edit the planned start of an operation that has not started: starts_on follows, after_start dates move. */
    public static function movePlannedStart(Operation $operation, string $newPlannedStart): void
    {
        $flow = StatusFlow::for('operation', $operation->operation_type);
        $old = $operation->starts_on?->toDateString();
        $operation->planned_start_on = $newPlannedStart;

        if ($operation->status === $flow->first()) {
            $operation->starts_on = $newPlannedStart;
        }

        $operation->save();
        $new = $operation->starts_on?->toDateString();

        if ($old !== null && $new !== null && $old !== $new) {
            ScheduleEngine::startMoved($operation, $old, $new);
        }
    }

    /**
     * Entries that point to the operation, by table (FR-M41.01-07): its
     * activities (cancelled ones too), ledger lines, schedule dates already
     * done, skipped or missed, and rows of other modules' tables that carry
     * operation_id (stock, labour, harvest ...).
     *
     * @return array<string, int>
     */
    public static function references(Operation $operation): array
    {
        $id = $operation->getKey();
        $out = [];

        $out['activities'] = DB::table('activities')->where('operation_id', $id)->count();
        $out['ledger_lines'] = Schema::hasColumn('ledger_lines', 'operation_id') ? DB::table('ledger_lines')->where('operation_id', $id)->count() : 0;
        $out['schedule_occurrences'] = DB::table('schedule_occurrences')
            ->join('schedules', 'schedules.id', '=', 'schedule_occurrences.schedule_id')
            ->where('schedules.operation_id', $id)
            ->whereIn('schedule_occurrences.status', ['done', 'skipped', 'missed'])
            ->count();

        foreach (self::otherTables() as $table) {
            $out[$table] = DB::table($table)->where('operation_id', $id)->count();
        }

        return array_filter($out);
    }

    /** Tables of other modules with an operation_id column (found, not listed by hand). @return list<string> */
    private static function otherTables(): array
    {
        $skip = ['operations', 'activities', 'schedules', 'schedule_occurrences', 'ledger_lines'];

        try {
            $rows = DB::select("select table_name from information_schema.columns where table_schema = current_schema() and column_name = 'operation_id'");
        } catch (\Throwable) {
            return [];
        }

        return array_values(array_diff(array_map(fn ($r) => (string) $r->table_name, $rows), $skip));
    }

    /**
     * Delete an operation with no entries (soft delete, audit); list-made
     * schedules without done, skipped or missed dates are cancelled with it
     * (FR-M06.04-15). Otherwise MSG-M41.01-04.
     */
    public static function delete(Operation $operation): void
    {
        $refs = self::references($operation);

        if ($refs !== []) {
            throw new OperationException('operations.msg.delete_blocked', ['n' => array_sum($refs)], 'operation');
        }

        DB::transaction(function () use ($operation) {
            foreach (ScheduleEngine::openSchedulesOf($operation) as $schedule) {
                DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->delete();
                $schedule->status = 'cancelled';
                $schedule->next_due_on = null;
                $schedule->save();
            }

            Audit::record(
                self::auditPrefix($operation->operation_type).'.deleted',
                $operation,
                $operation->optionLabel(),
                [],
                [],
                $operation->business_id,
            );

            $operation->delete();
        });
    }

    /** Call the type's hook method when it has one. */
    public static function hook(Operation $operation, string $method, mixed ...$args): mixed
    {
        $class = OperationSettings::get('hooks.'.$operation->operation_type);

        if (is_string($class) && class_exists($class) && method_exists($class, $method)) {
            return $class::$method($operation, ...$args);
        }

        return null;
    }
}
