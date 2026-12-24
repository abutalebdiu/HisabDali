<?php

namespace App\Modules\Operations\Support;

use App\Models\Operation;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M41.03 The schedule engine: makes dated occurrences from schedule rules,
 * marks missed ones, keeps them in step when a schedule or its operation
 * changes, and lists due items for a date range (SRS R1 Part 3a M41.03,
 * FR-M41.03-01 to -09). Added by hand.
 *
 *     ScheduleEngine::generate($schedule);                      // up to today + 60 days, idempotent
 *     ScheduleEngine::markMissed();                             // pending + 3 days passed → missed
 *     ScheduleEngine::dueItems($businessId, '2026-12-13', '2027-01-31');  // the "কাজ" list and calendar
 *
 * Every query names the business itself (withoutGlobalScope('business')),
 * so the nightly job (no business open) and the panel use the same code.
 * A schedule never posts anything (FR-M41.03-06).
 */
final class ScheduleEngine
{
    /** Make the schedule's occurrences up to the horizon; returns how many rows were added. */
    public static function generate(Schedule $schedule, ?string $today = null): int
    {
        // Batch 30: regular dues work their days out themselves.
        if ($schedule->status !== Schedule::ACTIVE || in_array($schedule->schedule_type, (array) OperationSettings::get('schedule.no_days'), true)) {
            return 0;
        }

        $today ??= OperationSettings::today();
        $horizon = CarbonImmutable::parse($today)->addDays((int) OperationSettings::get('schedule.horizon_days'))->toDateString();
        $from = self::generateFrom($schedule, $today);

        $dates = ScheduleRules::dates(
            (array) $schedule->rule,
            $schedule->starts_on->toDateString(),
            $schedule->ends_on?->toDateString(),
            $from,
            $horizon,
            self::operationStart($schedule),
            (int) OperationSettings::get('schedule.max_occurrences_per_run'),
        );

        $added = 0;

        if ($dates !== []) {
            $now = now();
            $rows = array_map(fn (string $d) => [
                'id' => (string) Str::uuid(),
                'business_id' => $schedule->business_id,
                'schedule_id' => $schedule->getKey(),
                'due_on' => $d,
                'status' => ScheduleOccurrence::PENDING,
                'created_at' => $now,
                'updated_at' => $now,
            ], $dates);

            $added = DB::table('schedule_occurrences')->insertOrIgnore($rows);
        }

        self::refreshNextDue($schedule);

        return $added;
    }

    /**
     * First day rows are made for: the schedule's own "generate_from" (set
     * when a crop list is applied late or a series is re-based), else the day
     * it was made, so a new schedule never gets a backlog of past dates.
     */
    private static function generateFrom(Schedule $schedule, string $today): string
    {
        $fields = (array) ($schedule->getAttribute('attributes') ?? []);
        $from = $fields['generate_from'] ?? ($schedule->created_at ? CarbonImmutable::parse($schedule->created_at)->setTimezone('Asia/Dhaka')->toDateString() : $today);

        return min((string) $from, $today);
    }

    /** The operation's start for after_start rules (started_on, else planned start). */
    public static function operationStart(Schedule $schedule): ?string
    {
        if (! $schedule->operation_id) {
            return null;
        }

        $op = Operation::withoutGlobalScope('business')->withTrashed()->find($schedule->operation_id);

        return $op?->starts_on?->toDateString() ?? $op?->planned_start_on?->toDateString();
    }

    /** next_due_on = the earliest open occurrence, else the next date of the rule. */
    public static function refreshNextDue(Schedule $schedule): void
    {
        $next = DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())
            ->whereIn('status', [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED])
            ->min('due_on');

        if ($next === null && $schedule->status === Schedule::ACTIVE) {
            $last = DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->max('due_on');
            $after = $last ? CarbonImmutable::parse($last)->addDay()->toDateString() : OperationSettings::today();
            $next = ScheduleRules::dates((array) $schedule->rule, $schedule->starts_on->toDateString(), $schedule->ends_on?->toDateString(), $after, '9999-12-31', self::operationStart($schedule), 1)[0] ?? null;
        }

        DB::table('schedules')->where('id', $schedule->getKey())->update(['next_due_on' => $next]);
        $schedule->next_due_on = $next;
    }

    /** Pending occurrences whose date plus missed_after_days has passed become missed (FR-M41.03-04). */
    public static function markMissed(?string $today = null, ?string $businessId = null): int
    {
        $today ??= OperationSettings::today();
        $cutoff = CarbonImmutable::parse($today)->subDays((int) OperationSettings::get('schedule.missed_after_days'))->toDateString();

        return DB::table('schedule_occurrences')
            ->when($businessId, fn ($q) => $q->where('business_id', $businessId))
            ->where('status', ScheduleOccurrence::PENDING)
            ->where('due_on', '<', $cutoff)
            ->update(['status' => ScheduleOccurrence::MISSED, 'updated_at' => now()]);
    }

    /** Status an occurrence goes back to when its activity is cancelled (FR-M13.05-12 pattern). */
    public static function reopenStatus(string $dueOn, ?string $today = null): string
    {
        $today ??= OperationSettings::today();
        $cutoff = CarbonImmutable::parse($today)->subDays((int) OperationSettings::get('schedule.missed_after_days'))->toDateString();

        return $dueOn < $cutoff ? ScheduleOccurrence::MISSED : ScheduleOccurrence::PENDING;
    }

    /** Remove pending occurrences from today on; past ones are never removed (FR-M41.03-07). */
    public static function removePendingFuture(Schedule $schedule, ?string $today = null): int
    {
        $today ??= OperationSettings::today();

        $n = DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())
            ->where('status', ScheduleOccurrence::PENDING)
            ->where('due_on', '>=', $today)
            ->delete();

        self::refreshNextDue($schedule);

        return $n;
    }

    /** Change a schedule's status (pause, resume, complete, cancel) by the entity_types flow. */
    public static function setStatus(Schedule $schedule, string $to): void
    {
        $from = $schedule->status;

        if ($from === $to) {
            return;
        }

        StatusFlow::for('schedule', $schedule->schedule_type)->check($from, $to);

        DB::transaction(function () use ($schedule, $to) {
            $schedule->status = $to;
            $schedule->version = (int) $schedule->version + 1;
            $schedule->save();

            if ($to === Schedule::ACTIVE) {
                self::generate($schedule);
            } else {
                self::removePendingFuture($schedule);
            }
        });
    }

    /**
     * An operation closed (completed → completed, abandoned → cancelled):
     * its open schedules end and their future pending dates go.
     */
    public static function closeForOperation(Operation $operation, string $scheduleStatus): int
    {
        $n = 0;

        foreach (self::openSchedulesOf($operation) as $schedule) {
            $schedule->status = $scheduleStatus;
            $schedule->version = (int) $schedule->version + 1;
            $schedule->save();
            self::removePendingFuture($schedule);
            $n++;
        }

        return $n;
    }

    /**
     * The operation's start moved: pending occurrences of its after_start
     * schedules move with it, in place (FR-M41.03-03, BR-M41.03-05).
     */
    public static function startMoved(Operation $operation, string $oldStart, string $newStart): int
    {
        $days = CarbonImmutable::parse($oldStart)->diffInDays(CarbonImmutable::parse($newStart), false);

        if ((int) $days === 0) {
            return 0;
        }

        $moved = 0;

        foreach (self::openSchedulesOf($operation) as $schedule) {
            if (($schedule->rule['freq'] ?? null) !== 'after_start') {
                continue;
            }

            $moved += self::shiftPending($schedule, (int) $days);
            self::generate($schedule);
        }

        return $moved;
    }

    /**
     * Move a schedule's pending occurrences by n days, in place; a moved date
     * on or before its latest done, skipped or missed date is removed,
     * because that work is already covered (BR-M06.04-05 (1), (2)).
     */
    public static function shiftPending(Schedule $schedule, int $days): int
    {
        if ($days === 0) {
            return 0;
        }

        $covered = DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())
            ->whereIn('status', [ScheduleOccurrence::DONE, ScheduleOccurrence::SKIPPED, ScheduleOccurrence::MISSED])
            ->max('due_on');

        $rows = DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())
            ->where('status', ScheduleOccurrence::PENDING)
            ->orderBy('due_on', $days > 0 ? 'desc' : 'asc')   // so no row lands on a date another still holds
            ->get(['id', 'due_on']);

        $moved = 0;

        foreach ($rows as $row) {
            $new = CarbonImmutable::parse($row->due_on)->addDays($days)->toDateString();

            if ($covered !== null && $new <= $covered) {
                DB::table('schedule_occurrences')->where('id', $row->id)->delete();

                continue;
            }

            $clash = DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->where('due_on', $new)->where('id', '!=', $row->id)->exists();

            if ($clash) {
                DB::table('schedule_occurrences')->where('id', $row->id)->delete();

                continue;
            }

            DB::table('schedule_occurrences')->where('id', $row->id)->update(['due_on' => $new, 'updated_at' => now()]);
            $moved++;
        }

        self::refreshNextDue($schedule);

        return $moved;
    }

    /** @return Collection<int, Schedule> */
    public static function openSchedulesOf(Operation $operation): Collection
    {
        return Schedule::withoutGlobalScope('business')
            ->where('business_id', $operation->business_id)
            ->where('operation_id', $operation->getKey())
            ->whereIn('status', [Schedule::ACTIVE, Schedule::PAUSED])
            ->get();
    }

    /** Skip an open occurrence with an optional reason (MSG-M41.03-04). */
    public static function skip(ScheduleOccurrence $occurrence, ?string $reason = null): void
    {
        if (! $occurrence->isOpen()) {
            throw new OperationException('operations.msg.occurrence_not_open', [], 'occurrence');
        }

        $occurrence->status = ScheduleOccurrence::SKIPPED;
        $occurrence->skip_reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 250) : null;
        $occurrence->save();

        if ($occurrence->schedule) {
            self::refreshNextDue($occurrence->schedule);
        }
    }

    /** Mark an open reminder done without an activity ("হয়ে গেছে", MSG-M41.03-06). */
    public static function markDone(ScheduleOccurrence $occurrence, ?string $on = null): void
    {
        if (! $occurrence->isOpen()) {
            throw new OperationException('operations.msg.occurrence_not_open', [], 'occurrence');
        }

        $occurrence->status = ScheduleOccurrence::DONE;
        $occurrence->done_on = $on ?? OperationSettings::today();
        $occurrence->save();

        if ($occurrence->schedule) {
            self::refreshNextDue($occurrence->schedule);
        }
    }

    /**
     * Due items of a business for a date range: stored occurrences, plus
     * expected dates beyond the stored horizon for active schedules (marked
     * projected; no actions, no reminders; FR-M06.04-11, FR-M41.03-09).
     *
     * Filters: operation_id, schedule_types (list), statuses (list of
     * occurrence statuses), projected (bool, default true).
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{key: string, occurrence: ?ScheduleOccurrence, schedule: Schedule, due_on: string, status: string, projected: bool, overdue: bool}>
     */
    public static function dueItems(string $businessId, string $from, string $to, array $filters = []): array
    {
        $today = OperationSettings::today();
        $types = $filters['schedule_types'] ?? null;
        // Batch 21: a driver's daily target is nobody's task, so it comes only when it is asked for by name.
        $quiet = $types ? [] : ScheduleLinks::quiet();
        $operationId = $filters['operation_id'] ?? null;
        $statuses = $filters['statuses'] ?? null;

        $occurrences = ScheduleOccurrence::withoutGlobalScope('business')
            ->with(['schedule' => fn ($q) => $q->withoutGlobalScope('business'), 'activity' => fn ($q) => $q->withoutGlobalScope('business')])
            ->where('schedule_occurrences.business_id', $businessId)
            ->whereBetween('due_on', [$from, $to])
            ->when($statuses, fn ($q) => $q->whereIn('status', (array) $statuses))
            ->whereHas('schedule', function ($q) use ($types, $operationId, $quiet) {
                $q->withoutGlobalScope('business')
                    ->when($types, fn ($t) => $t->whereIn('schedule_type', (array) $types))
                    ->whereNotIn('schedule_type', $quiet)
                    ->when($operationId, fn ($t) => $t->where('operation_id', $operationId));
            })
            ->orderBy('due_on')
            ->get();

        $items = [];
        $stored = [];

        foreach ($occurrences as $occ) {
            $due = $occ->due_on->toDateString();
            $stored[$occ->schedule_id.'|'.$due] = true;
            $items[] = [
                'key' => $occ->getKey(),
                'occurrence' => $occ,
                'schedule' => $occ->schedule,
                'due_on' => $due,
                'status' => $occ->status,
                'projected' => false,
                'overdue' => $occ->isOpen() && $due < $today,
            ];
        }

        $wantProjected = ($filters['projected'] ?? true) && ($statuses === null || in_array(ScheduleOccurrence::PENDING, (array) $statuses, true));
        $horizon = CarbonImmutable::parse($today)->addDays((int) OperationSettings::get('schedule.horizon_days'))->toDateString();
        $projectionEnd = CarbonImmutable::parse($today)->addDays((int) OperationSettings::get('calendar.projection_days'))->toDateString();

        if ($wantProjected && $to > $horizon) {
            $schedules = Schedule::withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('status', Schedule::ACTIVE)
                ->when($types, fn ($q) => $q->whereIn('schedule_type', (array) $types))
                ->whereNotIn('schedule_type', $quiet)
                ->when($operationId, fn ($q) => $q->where('operation_id', $operationId))
                ->get();

            foreach ($schedules as $schedule) {
                $end = min($to, $projectionEnd);
                $opEnd = $schedule->operation_id ? Operation::withoutGlobalScope('business')->whereKey($schedule->operation_id)->value('planned_end_on') : null;

                if ($opEnd) {
                    $end = min($end, CarbonImmutable::parse($opEnd)->toDateString());
                }

                $start = max($from, CarbonImmutable::parse($horizon)->addDay()->toDateString());

                if ($start > $end) {
                    continue;
                }

                foreach (ScheduleRules::dates((array) $schedule->rule, $schedule->starts_on->toDateString(), $schedule->ends_on?->toDateString(), $start, $end, self::operationStart($schedule), 200) as $d) {
                    if (isset($stored[$schedule->getKey().'|'.$d])) {
                        continue;
                    }

                    $items[] = [
                        'key' => $schedule->getKey().'|'.$d,
                        'occurrence' => null,
                        'schedule' => $schedule,
                        'due_on' => $d,
                        'status' => ScheduleOccurrence::PENDING,
                        'projected' => true,
                        'overdue' => false,
                    ];
                }
            }
        }

        usort($items, fn ($a, $b) => [$a['due_on'], $a['schedule']->title] <=> [$b['due_on'], $b['schedule']->title]);

        return $items;
    }

    /**
     * "আজকের কাজ / সামনের কাজ": open items due today or earlier (overdue
     * first), and pending items of the next days; plus reminders whose
     * reminder window has started (due − remind_before_days ≤ today).
     *
     * @return array{today: list<array<string, mixed>>, upcoming: list<array<string, mixed>>}
     */
    public static function taskBoard(string $businessId, int $upcomingDays = 14, array $filters = []): array
    {
        $today = OperationSettings::today();
        $back = CarbonImmutable::parse($today)->subDays(30)->toDateString();
        $ahead = CarbonImmutable::parse($today)->addDays($upcomingDays)->toDateString();

        $items = self::dueItems($businessId, $back, $ahead, $filters + [
            'statuses' => [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED],
            'projected' => false,
        ]);

        $board = ['today' => [], 'upcoming' => []];

        foreach ($items as $item) {
            $remindFrom = CarbonImmutable::parse($item['due_on'])->subDays((int) $item['schedule']->remind_before_days)->toDateString();
            $item['remind_from'] = $remindFrom;

            if ($item['due_on'] <= $today) {
                $board['today'][] = $item;
            } else {
                $item['reminding'] = $remindFrom <= $today;
                $board['upcoming'][] = $item;
            }
        }

        // Overdue (oldest first) before today's; missed ones stay until done or skipped.
        usort($board['today'], fn ($a, $b) => [$a['due_on'] === $today ? 1 : 0, $a['due_on']] <=> [$b['due_on'] === $today ? 1 : 0, $b['due_on']]);

        return $board;
    }

    /**
     * Open occurrences an activity of a type may fulfil, nearest date first
     * (the link suggestion of FR-M41.02-05).
     *
     * @return Collection<int, ScheduleOccurrence>
     */
    public static function matchesFor(Operation $operation, ?string $activityType, string $doneOn, ?string $keep = null): Collection
    {
        $window = (int) OperationSettings::get('schedule.match_window_days');
        $from = CarbonImmutable::parse($doneOn)->subDays($window + 30)->toDateString();
        $to = CarbonImmutable::parse($doneOn)->addDays($window)->toDateString();

        return ScheduleOccurrence::withoutGlobalScope('business')
            ->with(['schedule' => fn ($q) => $q->withoutGlobalScope('business')])
            ->where('business_id', $operation->business_id)
            ->where(function ($q) use ($keep, $from, $to) {
                $q->where(fn ($o) => $o->whereIn('status', [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED])->whereBetween('due_on', [$from, $to]))
                    ->when($keep, fn ($k) => $k->orWhere('id', $keep));
            })
            ->whereHas('schedule', fn ($q) => $q->withoutGlobalScope('business')->where('operation_id', $operation->getKey())
                ->when($activityType, fn ($t) => $t->where(fn ($w) => $w->where('activity_type', $activityType)->orWhereNull('activity_type'))))
            ->get()
            ->sortBy(fn (ScheduleOccurrence $o) => abs(CarbonImmutable::parse($doneOn)->diffInDays($o->due_on, false)))
            ->values();
    }
}
